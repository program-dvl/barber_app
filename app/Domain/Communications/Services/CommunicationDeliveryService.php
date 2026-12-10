<?php

namespace App\Domain\Communications\Services;

use App\Domain\Billing\Models\AppSumoLicense;
use App\Domain\Billing\Services\EffectiveBusinessAccess;
use App\Domain\Billing\Services\EntitlementEvaluator;
use App\Domain\Billing\Services\EntitlementUsageManager;
use App\Domain\Billing\Services\SmsCreditWallet;
use App\Domain\Communications\Contracts\EmailChannelProvider;
use App\Domain\Communications\Contracts\MobileChannelProvider;
use App\Domain\Communications\Data\OutboundCommunication;
use App\Domain\Communications\Exceptions\CommunicationProviderException;
use App\Domain\Communications\Models\CommunicationActionLink;
use App\Domain\Communications\Models\CommunicationConversation;
use App\Domain\Communications\Models\CommunicationDeliveryAttempt;
use App\Domain\Communications\Models\CommunicationMessage;
use App\Domain\Communications\Models\CommunicationSenderProfile;
use App\Domain\MoneyCommerce\Services\ReceiptPdfService;
use App\Domain\SchedulingOperations\Models\Appointment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class CommunicationDeliveryService
{
    public function __construct(
        private readonly EmailChannelProvider $email,
        private readonly MobileChannelProvider $mobile,
        private readonly CommunicationTemplateRenderer $renderer,
        private readonly CommunicationActionLinkService $links,
        private readonly CommunicationConsentService $consent,
        private readonly CommunicationTemplateService $templates,
        private readonly EntitlementUsageManager $usage,
        private readonly EntitlementEvaluator $entitlements,
        private readonly CommunicationFallbackService $fallbacks,
        private readonly EffectiveBusinessAccess $access,
        private readonly ClientEmailAllowance $clientEmailAllowance,
    ) {}

    public function deliver(CommunicationMessage|int $message): CommunicationMessage
    {
        $messageId = $message instanceof CommunicationMessage ? $message->id : $message;
        $attempt = DB::transaction(function () use ($messageId): ?CommunicationDeliveryAttempt {
            $current = CommunicationMessage::query()->with(['intent', 'template', 'actionLink'])->lockForUpdate()->findOrFail($messageId);
            // Only a due queued/retried message owns permission to enter the
            // provider call. Duplicate queue deliveries and concurrent sweeps
            // observe `sending` and return without contacting the provider.
            if (! in_array($current->status, ['queued', 'retried'], true)) {
                return null;
            }
            if ($current->next_attempt_at && $current->next_attempt_at->isFuture()) {
                return null;
            }
            $license = $this->access->lifetimeOnly($current->business);
            if ($reason = $this->planSuppression($current, $license)) {
                $this->suppress($current, $reason);

                return null;
            }
            if ($current->channel === 'email' && $current->attempt_count > 0 && $current->provider
                && $current->provider !== $this->email->name()
                && ! in_array($current->last_error_code, ['provider_not_configured', 'resend_http_429', 'ses_throttled', 'ses_authentication_failed', 'ses_sender_rejected', 'ses_configuration_set_missing', 'ses_sending_paused'], true)) {
                $current->update(['status' => 'failed', 'failed_at' => now(), 'last_error_code' => 'provider_changed_requires_review', 'last_error_class' => 'terminal', 'next_attempt_at' => null]);
                $this->refreshIntent($current);

                return null;
            }
            if ($current->channel !== 'email' && ! in_array($current->channel, config('communications.client_mobile_channels', ['sms']), true)) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => 'channel_paused', 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            if ($current->channel !== 'email' && $current->category === 'marketing' && ! config('communications.mobile_marketing_enabled', false)) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => 'mobile_marketing_paused', 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            $decision = $this->consent->decision(
                $this->templates->settings($current->business_id), $current->client,
                $current->channel, $current->recipient, $current->category, $current->legal_basis,
            );
            if (! $decision['allowed']) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => $decision['reason'], 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            if (in_array($current->intent->intent_type, ['visit_review', 'payment_receipt'], true) && $current->intent->source_type === Appointment::class) {
                $visit = Appointment::query()->where('business_id', $current->business_id)->find($current->intent->source_id);
                $blocked = ! $visit || app(VisitEmailService::class)->blocked($visit, $current->intent->intent_type, $current->intent->event_type !== 'visit.email.manual');
                if ($blocked) {
                    $current->update(['status' => 'suppressed', 'suppression_reason' => 'visit_email_no_longer_eligible', 'next_attempt_at' => null]);
                    $this->refreshIntent($current);

                    return null;
                }
            }
            if ($this->preferenceWithdrawn($current)) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => 'channel_preference_withdrawn', 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            if ($this->obsoleteReminder($current)) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => 'source_cancelled_or_rescheduled', 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            $smsProfile = $current->channel === 'sms' ? CommunicationSenderProfile::query()
                ->where('business_id', $current->business_id)->where('channel', 'sms')->where('status', 'active')
                ->find($current->communication_sender_profile_id) : null;
            $platformChanged = $smsProfile?->mode === 'platform' && (
                $smsProfile->provider !== (config('communications.transport_mode') === 'fake' ? 'fake' : 'twilio')
                || (bool) data_get($smsProfile->capabilities, 'simulation') !== (config('communications.transport_mode') !== 'live')
                || data_get($smsProfile->capabilities, 'messaging_service_sid') !== config('communications.twilio.messaging_service_sid')
                || (config('communications.transport_mode') === 'live' && (
                    $smsProfile->sender_identifier !== config('communications.twilio.sms_from')
                    || $smsProfile->provider_account_sid_hash !== hash('sha256', (string) config('communications.twilio.account_sid'))
                ))
            );
            if ($current->channel === 'sms' && (! $smsProfile || $platformChanged)) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => 'sender_not_ready', 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            if ($reason = $this->invalidConversationReply($current)) {
                $updates = ['status' => 'suppressed', 'suppression_reason' => $reason, 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            if ($current->attempt_count >= $current->max_attempts) {
                $updates = ['status' => 'failed', 'failed_at' => now(), 'last_error_code' => 'retry_limit_reached', 'last_error_class' => 'terminal', 'next_attempt_at' => null];
                $this->releaseMobileAllowance($current, $updates);
                $current->update($updates);
                $this->refreshIntent($current);

                return null;
            }
            if ($reason = $this->reserveClientEmail($current, $license)) {
                $this->suppress($current, $reason);

                return null;
            }
            if ($current->channel !== 'email' && ! $current->entitlement_charged_at) {
                if ($current->channel === 'sms' && $current->business->subscription?->capacity_snapshot) {
                    try {
                        $rendered = $this->renderer->render($current->template, $this->deliveryVariables($current));
                    } catch (Throwable) {
                        $current->update(['status' => 'failed', 'last_error_code' => 'template_render_failed', 'last_error_class' => 'terminal', 'failed_at' => now()]);
                        $this->refreshIntent($current);

                        return null;
                    }
                    $quantity = app(SmsSegmentCounter::class)->credits($rendered['body']);
                    $reserved = app(SmsCreditWallet::class)->reserve($current, $quantity);
                } else {
                    $reserved = $this->usage->reserve($current->business, 'messaging.monthly_allowance');
                }
                if (! $reserved) {
                    $current->update(['status' => 'suppressed', 'suppression_reason' => 'plan_limit', 'next_attempt_at' => null]);
                    $this->refreshIntent($current);

                    return null;
                }
                $current->entitlement_charged_at = now();
            }
            $number = $current->attempt_count + 1;
            $provider = $current->channel === 'email' ? $this->email->name() : $this->mobile->name();
            $current->update(['status' => 'sending', 'attempt_count' => $number, 'provider' => $provider, 'next_attempt_at' => null, 'entitlement_charged_at' => $current->entitlement_charged_at]);

            return CommunicationDeliveryAttempt::query()->create([
                'business_id' => $current->business_id, 'communication_message_id' => $current->id,
                'attempt_number' => $number, 'idempotency_key' => $current->idempotency_key,
                'status' => 'started', 'provider' => $provider, 'started_at' => now(),
            ]);
        }, 3);
        if (! $attempt) {
            return CommunicationMessage::query()->findOrFail($messageId);
        }

        $message = CommunicationMessage::query()->with(['intent', 'template', 'actionLink'])->findOrFail($messageId);
        try {
            $variables = $this->deliveryVariables($message);
            $rendered = $this->renderer->render($message->template, $variables);
            $outbound = new OutboundCommunication(
                $message->recipient, $rendered['subject'], $rendered['body'], $message->idempotency_key,
                $message->intent->correlation_id, $message->template->provider_template_id, $rendered['variables'],
                $message->channel, $message->business_id, $message->communication_sender_profile_id,
                $message->intent->intent_type === 'conversation_reply',
                $message->channel === 'email' ? app(ClientNotificationEmail::class)->render(
                    in_array(data_get($message->template->fallbacks, '__platform_revision'), [CommunicationTemplateService::PLATFORM_REVISION, CommunicationTemplateService::EMAIL_PLATFORM_REVISION], true) ? $message->intent->intent_type : null,
                    [...$variables, ...$rendered['variables']], $rendered['body'], $rendered['subject'],
                ) : null,
                $message->channel === 'email' && $message->intent->intent_type === 'payment_receipt' ? app(ReceiptPdfService::class)->attachments($message) : [],
            );
            if (! $this->licenseAllowsProviderCall($message, $attempt)) {
                return $message->fresh(['attempts', 'intent']);
            }
            $result = $message->channel === 'email' ? $this->email->send($outbound) : $this->mobile->send($outbound);
            DB::transaction(function () use ($message, $attempt, $result, $rendered): void {
                $current = CommunicationMessage::query()->lockForUpdate()->findOrFail($message->id);
                $current->update([
                    'status' => 'sent', 'provider_message_id' => $result->providerMessageId,
                    'provider_state_at' => now(), 'sent_at' => now(), 'failed_at' => null,
                    'last_error_code' => null, 'last_error_class' => null,
                    'subject_hash' => hash('sha256', $rendered['subject']), 'body_hash' => hash('sha256', $rendered['body']),
                ]);
                $attempt->update(['status' => 'sent', 'provider_request_id' => $result->providerRequestId, 'provider_message_id' => $result->providerMessageId, 'finished_at' => now()]);
                $this->refreshIntent($current);
            });
            if ($message->channel === 'sms' && $this->mobile->name() === 'twilio') {
                try {
                    app(CommunicationProviderCallbackService::class)->reconcilePendingTwilio($message->id);
                } catch (Throwable) {
                    // The send is already accepted. The scheduled reconciliation
                    // retries callback processing without repeating the SMS.
                    Log::warning('Twilio delivery evidence awaits scheduled processing.', ['message_id' => $message->id]);
                }
            }
        } catch (CommunicationProviderException $error) {
            $this->recordFailure($message, $attempt, $error->safeCode, $error->retryable, true);
            $this->activateFallbackIfFailed($message);
            if ($error->retryable && $message->attempt_count < $message->max_attempts) {
                throw $error;
            }
        } catch (ValidationException $error) {
            $this->recordFailure($message, $attempt, 'template_render_failed', false, true);
            $this->activateFallbackIfFailed($message);
        } catch (Throwable $error) {
            $retryable = $message->channel === 'email' && $message->provider !== 'ses';
            $this->recordFailure($message, $attempt, 'unexpected_provider_error', $retryable, false);
            $this->activateFallbackIfFailed($message);
            if ($retryable && $message->attempt_count < $message->max_attempts) {
                throw $error;
            }
        }

        return $message->fresh(['attempts', 'intent']);
    }

    private function licenseAllowsProviderCall(CommunicationMessage $message, CommunicationDeliveryAttempt $attempt): bool
    {
        // A refund or a paid term may take effect while the message is rendered.
        if (! $license = $this->access->lifetimeOnly($message->business)) {
            return true;
        }

        return DB::transaction(function () use ($message, $attempt, $license): bool {
            $current = CommunicationMessage::query()->lockForUpdate()->findOrFail($message->id);
            $reason = $this->planSuppression($current, $license) ?? $this->reserveClientEmail($current, $license);
            if (! $reason) {
                return true;
            }

            $this->suppress($current, $reason);
            $attempt->update(['status' => 'suppressed', 'finished_at' => now()]);

            return false;
        }, 3);
    }

    private function planSuppression(CommunicationMessage $message, ?AppSumoLicense $license): ?string
    {
        if ($license?->revoked_at) {
            return 'plan_access_ended';
        }

        return $license && $message->channel !== 'email' ? 'text_not_included' : null;
    }

    private function reserveClientEmail(CommunicationMessage $message, ?AppSumoLicense $license): ?string
    {
        return $license && $message->channel === 'email' && ! $this->clientEmailAllowance->reserve($license, $message)
            ? 'client_email_allowance_used'
            : null;
    }

    private function suppress(CommunicationMessage $message, string $reason): void
    {
        $updates = ['status' => 'suppressed', 'suppression_reason' => $reason, 'next_attempt_at' => null];
        $this->releaseMobileAllowance($message, $updates);
        $message->update($updates);
        $this->refreshIntent($message);
    }

    /** Stop waiting work atomically when a manager pauses a channel. */
    public function pauseChannel(int $businessId, string $channel): void
    {
        DB::transaction(function () use ($businessId, $channel): void {
            CommunicationMessage::query()->where('business_id', $businessId)->where('channel', $channel)
                ->whereIn('status', ['queued', 'retried', 'held'])->orderBy('id')->lockForUpdate()->get()
                ->each(function (CommunicationMessage $message): void {
                    $updates = ['status' => 'suppressed', 'suppression_reason' => 'channel_paused', 'next_attempt_at' => null];
                    $this->releaseMobileAllowance($message, $updates);
                    $message->update($updates);
                    $this->refreshIntent($message);
                });
        });
    }

    /** @return array<string,mixed> */
    private function deliveryVariables(CommunicationMessage $message): array
    {
        $variables = $message->template_variables ?? [];
        if ($id = $variables['__action_link_id'] ?? null) {
            $link = CommunicationActionLink::query()->where('business_id', $message->business_id)->findOrFail($id);
            $this->links->assertUsable($link);
            $key = $link->purpose === 'feedback' ? 'feedback_link' : 'action_link';
            $variables[$key] = $message->channel === 'sms' ? $this->links->shortUrl($link) : $this->links->url($link);
            if ($message->channel === 'sms' && $link->target_type === Appointment::class
                && in_array($link->purpose, ['appointment_view', 'appointment_rebook', 'appointment_payment'], true)) {
                // The secure appointment page already has the captured address,
                // arrival notes and directions; avoid a second long SMS URL.
                unset($variables['__location_footer']);
            }
        }
        if ($id = $variables['__unsubscribe_link_id'] ?? null) {
            $link = CommunicationActionLink::query()->where('business_id', $message->business_id)->findOrFail($id);
            $this->links->assertUsable($link);
            $variables['unsubscribe_link'] = $message->channel === 'sms' ? $this->links->shortUrl($link) : $this->links->url($link);
        }
        unset($variables['__action_link_id'], $variables['__unsubscribe_link_id']);

        return $variables;
    }

    private function recordFailure(CommunicationMessage $message, CommunicationDeliveryAttempt $attempt, string $code, bool $retryable, bool $releaseTerminalAllowance): void
    {
        DB::transaction(function () use ($message, $attempt, $code, $retryable, $releaseTerminalAllowance): void {
            $current = CommunicationMessage::query()->lockForUpdate()->findOrFail($message->id);
            $willRetry = $retryable && $current->attempt_count < $current->max_attempts;
            $delay = [1 => 60, 2 => 300, 3 => 900][$current->attempt_count] ?? 1800;
            $updates = [
                'status' => $willRetry ? 'retried' : 'failed', 'last_error_code' => $code,
                'last_error_class' => $willRetry ? 'transient' : 'terminal',
                'next_attempt_at' => $willRetry ? now()->addSeconds($delay) : null,
                'failed_at' => $willRetry ? null : now(),
            ];
            if (! $willRetry && $releaseTerminalAllowance) {
                $this->releaseMobileAllowance($current, $updates);
            }
            $current->update($updates);
            $attempt->update(['status' => $willRetry ? 'retried' : 'failed', 'error_code' => $code, 'error_class' => $willRetry ? 'transient' : 'terminal', 'finished_at' => now()]);
            $this->refreshIntent($current);
        });
    }

    /** @param array<string, mixed> $updates */
    private function releaseMobileAllowance(CommunicationMessage $message, array &$updates): void
    {
        if ($message->channel === 'email' || ! $message->entitlement_charged_at) {
            return;
        }

        if (DB::table('sms_usage_reservations')->where('communication_message_id', $message->id)->exists()) {
            app(SmsCreditWallet::class)->release($message);
        } else {
            $this->usage->release($message->business, 'messaging.monthly_allowance', $message->entitlement_charged_at);
        }
        $updates['entitlement_charged_at'] = null;
    }

    private function obsoleteReminder(CommunicationMessage $message): bool
    {
        if ($message->intent->intent_type !== 'appointment_reminder' || $message->intent->source_type !== Appointment::class) {
            return false;
        }
        $appointment = Appointment::query()->where('business_id', $message->business_id)->find($message->intent->source_id);

        if (! $appointment || $appointment->starts_at_utc->lessThanOrEqualTo(now())) {
            return true;
        }
        if (preg_match('/^appointment:\d+:reminder:(\d+):\d+$/', $message->intent->event_key, $match)
            && (int) $match[1] !== $appointment->starts_at_utc->getTimestamp()) {
            return true;
        }

        return in_array($appointment->status, ['cancelled_by_client', 'cancelled_by_shop', 'rescheduled', 'completed', 'no_show'], true);
    }

    private function preferenceWithdrawn(CommunicationMessage $message): bool
    {
        $preferences = $message->client?->communication_preferences ?? [];
        if (($preferences[$message->channel] ?? null) === false) {
            return true;
        }
        if ($message->intent->source_type !== Appointment::class) {
            return false;
        }
        $appointment = Appointment::query()->where('business_id', $message->business_id)->find($message->intent->source_id);

        return $appointment && (($appointment->communication_preferences[$message->channel] ?? null) === false);
    }

    private function invalidConversationReply(CommunicationMessage $message): ?string
    {
        if ($message->intent->intent_type !== 'conversation_reply') {
            return null;
        }
        if ($message->intent->source_type !== CommunicationConversation::class) {
            return 'conversation_reply_invalid';
        }
        $conversation = CommunicationConversation::query()->where('business_id', $message->business_id)
            ->with('senderProfile')->find($message->intent->source_id);
        $settings = $this->templates->settings($message->business_id);
        if (! $conversation || $conversation->client_id !== $message->client_id || $conversation->channel !== $message->channel
            || $conversation->communication_sender_profile_id !== $message->communication_sender_profile_id
            || $conversation->senderProfile?->mode !== 'branded' || $conversation->senderProfile?->status !== 'active'
            || $settings->sender_mode !== 'branded' || ! $settings->two_way_enabled
            || ! $this->entitlements->decide($message->business, 'messaging.two_way')->allowed) {
            return 'conversation_reply_unavailable';
        }
        if ($message->channel === 'whatsapp' && (! $conversation->last_message_at || $conversation->last_message_at->lt(now()->subHours(24)))) {
            return 'conversation_reply_window_closed';
        }

        return null;
    }

    private function refreshIntent(CommunicationMessage $message): void
    {
        $intent = $message->intent()->first();
        $states = $intent->messages()->pluck('status');
        $status = $states->contains('delivered') ? 'delivered'
            : ($states->every(fn ($state) => $state === 'suppressed') ? 'suppressed'
                : ($states->contains('failed') && ! $states->contains(fn ($state) => in_array($state, ['queued', 'sending', 'retried', 'sent'], true)) ? 'failed'
                    : ($states->contains('sent') ? 'sent' : 'queued')));
        $intent->update(['status' => $status]);
    }

    private function activateFallbackIfFailed(CommunicationMessage $message): void
    {
        $fresh = $message->fresh();
        if ($fresh->status === 'failed') {
            $this->fallbacks->activateAfterDefinitiveFailure($fresh);
        }
    }
}
