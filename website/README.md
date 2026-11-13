# LI-System Arabic public website

Static Bootstrap 5.3 RTL marketing/identity website at `website/index.html`. No backend or patient information is accessed.

## Local preview
```bash
cd website
python -m http.server 8080
```
Visit http://localhost:8080. The Bootstrap RTL stylesheet is fetched from jsDelivr; production deployments should pin integrity and preferably self-host vetted assets.

## Download release policy
Windows, iOS and Android download buttons are **deliberately disabled** because no signed installers, official App Store listing, or Play Store listing have been verified. Do not substitute example URLs, unsigned executables or arbitrary third-party stores. Publish only approved HTTPS release destinations after release signing, verification and an independent review. Prefer official App Store / Play Store links and a signed Windows installer release channel. Consider release metadata fetched from a same-origin authenticated deployment manifest, with strict allowlisting and integrity review, in a separate change.

## Security and deployment
Static page: no credentials, cookies, forms, analytics, inline third-party scripts or patient data. Use production HTTPS, CSP, HSTS, X-Content-Type-Options, Referrer-Policy and frame-ancestors restrictions at the hosting edge; the HTML meta referrer tag is only defense in depth. Bootstrap is CSS-only and uses no JavaScript bundle. Perform dependency, accessibility, responsive and browser testing before publishing. This is a marketing website, not a working LIS or app distribution service.

## Skeleton-loading pattern
The site is static and its content is available immediately, so adding fake loading placeholders would degrade accessibility. For future real asynchronous API/download-manifest sections, use skeleton placeholders while loading, a real empty/error state, `aria-busy`, and `prefers-reduced-motion` support; never show skeletons without a real loading operation.
