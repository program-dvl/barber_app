# Barbershop video release

Related: [public website](../modules/public-website.md), FR-01/19, PRD sections 3/4.

The app contains the web export and optimized poster only. The Remotion build
project remains outside the app, in the owner's Movies delivery package.

## First public rollout

1. Deploy the PHP/Vue changes and the tracked assets together. Keep MP4 delivery
   public at `/videos/marketing/barbershop-day-v1.mp4` and poster delivery public
   at `/images/marketing/barbershops/video-poster-v1.webp`. These are stable,
   versioned URLs without expiring signatures or account checks.
2. The tracked first verified public timestamp is `2026-11-30T17:48:03Z`. Override only if a more accurate release record is established in
   `BARBERSHOP_VIDEO_PUBLISHED_AT`, using ISO 8601 with seconds and a time zone.
   Rebuild the Laravel configuration cache. Keep that first-publication value
   on later deployments of the same video. Do not substitute the creation date,
   this document's date or an automatically changing request timestamp.
3. Verify the real page, MP4 and poster on the canonical host. Confirm MP4
   Content-Type `video/mp4`, WebP Content-Type `image/webp`, byte-range playback
   and seeking, public crawler access, and normal static-asset cache behavior.
4. Inspect rendered HTML for one player/source, one VideoObject, one H1 and one
   canonical link. Match contentUrl/thumbnailUrl to working public files, and
   confirm uploadDate now contains the actual recorded publication time.
5. At desktop, 390px and 320px: verify video-first mobile order, preview hover
   and focus, native play/pause/fullscreen, captions, trial/sample links and
   navigation away while playing. Block the MP4 once to confirm the single
   inline notice and its sample-day action, then remove the test block.
6. Confirm the initial network trace has a small poster request and no MP4
   request before play, including hover. Validate the deployed schema with
   Google's Rich Results Test and inspect Search Console after crawling.

Without a real publication timestamp, the VideoObject intentionally omits
uploadDate; the video can play, but Google-required metadata is incomplete.
The page explains a product and does not become a dedicated watch page merely
because it embeds a video. No video indexation or ranking improvement is
established by local tests.

References checked 2026-11-30:

- [Google video guidance](https://developers.google.com/search/docs/appearance/video)
- [VideoObject requirements](https://developers.google.com/search/docs/appearance/structured-data/video)

## Local evidence

Client/SSR production builds and the 28-entry frontsite bundle budget pass.
The native video, metadata and existing industry pages have feature/SSR checks
in `BarbershopVideoTest` and `SolutionsTest`. Browser checks observed a poster
request without an MP4 request before play, actual mobile playback, one H1 and
one VideoObject. A blocked source triggered AppNotice; the initial recovery was
changed to a sample-day anchor following the owner's removal of the transcript.
The original transcript remains only in metadata and the standalone video source
package. Production rollout and its timestamp are pending.
