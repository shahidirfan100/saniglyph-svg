# SaniGlyph SVG roadmap

## WordPress.org priorities for 12 December 2026

GitHub readme stable tag **1.1.10**. [Directory snapshot](https://wordpress.org/plugins/saniglyph-svg/) **1.1.10**, fewer than 10 active installations.

Designers care about preserving a logo as much as enabling the upload. Show how accepted artwork renders and explain when an unsupported file must be exported again.

### Alternatives a user might consider

| Directory listing | Documented workflow | Active installs |
| --- | --- | --- |
| [Listing](https://wordpress.org/plugins/safe-svg/) | Safe SVG offers upload sanitization, Media Library support and an SVG block. | 1+ million |
| [Listing](https://wordpress.org/plugins/svg-support/) | SVG Support combines upload controls with inline display options. | 1+ million |

These are published descriptions and rounded install bands observed on the review date. They do not measure search position or comparative performance.

### Next two decisions

1. **First release check** — Create 24 original fixtures covering gradients, clipping, strokes, text and accessible titles. Compare approved files before and after optional optimization. Document unsupported constructs.
2. **Next milestone** — Check administrator and limited uploader roles across media, shortcode and block views. Require consistent decisions, no unexplained visual changes and useful guidance for every rejection.

### Listing experiment

- **Proposed short description** — Upload SVGs by role, preview artwork in the Media Library and keep validation enabled for every upload.
- **First screenshot** — Compare a gradient logo in the source viewer, Media Library and editor. Pair an unsupported export with a plain-language reason.
- **FAQ to answer** — Why was my SVG rejected, and which export settings should I try?

Record the first 20 WordPress.org results for “WordPress SVG upload preserve gradients” in the same locale each week for eight weeks. Record absence as outside the first 20. Keep the slug fixed. Compare four weeks before and after the description change, log release dates and track the public install band. Treat 10+ active installs as a planning target, not a prediction. If visibility improves without a band change, observe five first-time users attempting the pictured task before adding features.

## 25 December 2026: candidate 1.1.11 (not released)

- Scope: 24 original accepted-artwork fixtures and rejection cases, option preservation, role checks, attachment preview metadata, shortcode/block output, and conservative optimizer fixes. Native WordPress settings layout stays in place; error notices persist until the next action. Real-browser testing found two block layout inconsistencies: the editor ignored explicit dimensions and the front-end block lacked the standard WordPress wrapper. The candidate corrects both; mobile checkbox labels wrap consistently.
- The fixture suite is a source/DOM regression check. Pixel-equivalence across browsers and real Illustrator/Figma exports remains a separate acceptance task; do not infer it from markup checks.
- Competitor recheck: [Safe SVG](https://wordpress.org/plugins/safe-svg/) documents role-restricted uploads, media previews, optional SVGO, and inline stylesheet isolation. [SVG Support](https://wordpress.org/plugins/svg-support/) documents inline presentation, role controls, minification and editor integration. These are listing claims, not independent benchmark results. SaniGlyph's practical differentiator is predictable acceptance and preservation of approved artwork.
- Next: measure the full artwork workflow in Media Library and Gutenberg, investigate stylesheet isolation and custom upload integration coverage without loosening validation, and continue collecting real screenshots after each UI change.
- Release gate: CI, exact upgrade from 1.1.10, review approval, then release. Do not merge or publish automatically before owner approval.

## Browser release gate

- Require both current WordPress/PHP and minimum compatibility checks for release; the Chromium browser regression uses Chrome DevTools Protocol to record console errors, uncaught exceptions, failed network loads and unexpected HTTP errors. The synthetic save denial and the deliberately rejected SVG upload are counted and matched by exact endpoint, method, status and test marker or explicitly armed request. WordPress's HTML uploader's rejection returns HTTP 500; the rejection message is separately required.
- Test desktop, tablet and narrow mobile settings and public SVG layout; retain diagnostic JSON, screenshots and Playwright trace, including navigation duration and request counts. This adds CI coverage, not a speed claim or cross-browser visual guarantee.
