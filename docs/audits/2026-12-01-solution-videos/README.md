# Complete solution explainer library — 2026-12-01

Scope: owner-authorized acquisition presentation for all remaining `/solutions/{slug}` pages, under FR-01/19 and the public-website specification. No specialist product capability is added.

## Media review

Eight separate six-scene Remotion films cover salons, independent stylists, medspas, fitness/recovery, physical therapy, health practices, pet grooming and tanning studios. Each has AI narration, a quiet music bed, burned-in captions, a clean poster and a tailored fit check. Reviewed representative frames from all 48 scenes. Corrected caption positioning and shortened timing-bar labels before the final exports. Individual review PNGs resolved contact-sheet scaling artifacts.

[Media manifest](media.json) records actual web-file durations, sizes and faststart checks. All eight are 1280×720 H.264/yuv420p with AAC audio; the MP4 moov box precedes mdat. Website files are 3.74–4.23 MB; posters are 48–65 KB. Narration is normalized with a -16 LUFS target and the final half-second fades the remaining bed. The app contains only website MP4/WebP exports, without Remotion or a new player dependency.

Editable source, 1080p masters, web files, scripts and timed VTT captions are saved outside the app at `/Users/dhavalprajapati/Movies/ClipperDesk-Remaining-Solution-Videos`. The source archive includes all twelve industry compositions plus the original barbershop project.

## Browser verification — local

At 390px, all eight final native players reached readyState 4 and progressed beyond four seconds, with visible captions. Reviewed each phone screenshot. At 320px, all 13 detail pages had document width 320px and video before H1. At 1440px, every detail page used 496.398px/671.602px columns, a 48px gap and 671.602px-wide video; no horizontal overflow. This includes the previously corrected portrait variant.

On medspas, a cache-disabled Network trace showed only the WebP poster before play. Hover produced no MP4 request. Blocking the exact MP4 showed one restrained AppNotice at 320px. Its own “Try a sample day” link moved to the visible fictional timing exercise (section y≈206px). Removed the test block, restored cache behavior and reset viewport overrides afterward.

## Scope and SEO

Existing HTML workflow and suitability guidance remain intact. Clinical-related films explicitly use fictional data and require independent suitability review. Grooming keeps human-owner records and manual pet context; tanning excludes device/exposure controls. No new deposits, memberships, clinical records or specialist integrations are promised.

Each detail page uses its own configured title, asset, duration, poster and narration transcript through the shared VideoObject graph. There is one native player and one H1, no autoplay, preload none, no exact-runtime sales label and no written walkthrough disclosure. New publication dates stay absent until public availability is verified. Google Rich Results Test/Search Console indexing remains a separate deployed check; these supporting solution pages are not claimed dedicated watch pages.

## Production evidence and release boundary

The prior spa, nail, massage and studio videos were found in canonical production HTML. Each public MP4 returned HTTP 206, video/mp4 and exactly the requested 1,024 bytes, with correct total size. Recorded response times: 2026-12-01T02:40:57Z for spas/nails/massage and 02:40:58Z for tattoo/piercing. Their tracked publication values now preserve that verification. The eight new films and these publication metadata changes are local release work until separately observed on production.

See [deployment checks](../../deployment/industry-videos.md). Do not treat a Git push as production verification.

## Automated validation

Production client and SSR builds pass. All 28 frontsite route budgets pass. Full Marketing tests: 364 passed, three optional SSR checks skipped (6,015 assertions). The focused built-SSR run passes all 30 tests (871 assertions). PHP formatting and diff whitespace checks pass. Updated the former salon-without-video expectation to verify that its own film is used and barbershop content remains isolated.
