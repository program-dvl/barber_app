# Industry video release

Related: [public website](../modules/public-website.md), FR-01/19.

Deploy the shared player, PHP metadata and all eight assets together. For each industry slug in `config/marketing-videos.php` (barbershops uses its existing singular filename), the public files are `/videos/marketing/{slug}-day-v1.mp4` and `/images/marketing/{slug}/video-poster-v1.webp`. Rebuild client/SSR and Laravel configuration cache and restart SSR through the normal release process.

Verify canonical page HTML contains one native player, one H1 and one VideoObject with matching title, duration, transcript and public media URLs. Confirm MP4 HTTP 206 byte ranges, `video/mp4`, WebP delivery, real mobile playback and captions. Initial load/hover must not request MP4 bytes. At 320px/390px video precedes H1 and there is no horizontal overflow; desktop shows copy beside video. Media failure must show one AppNotice whose sample link reaches the timing exercise.

Record the actual first public availability timestamp in each config entry after verifying deployment, retain it on future releases, and redeploy configuration. Until then uploadDate is deliberately absent. Validate with Google Rich Results Test and follow Search Console after crawling; playback or local JSON validation is not indexing evidence.

Editable Remotion source, narration, captions and masters stay outside the app. No player dependency or third-party media embed is required.

The existing spa/nail/massage/studio films were observed public on 2026-12-01 at 02:40:57Z/02:40:58Z; their tracked dates now preserve that evidence. This does not establish Google video indexing. New remaining films still need their own deployment checks and dates.
