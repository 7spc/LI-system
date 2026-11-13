# Cloudflare Pages public preview

This publishes ONLY the static `website/` folder. The Laravel backend, IAM, database, and private repository remain private. Do not deploy patient data or credentials.

## One-time account setup (must be performed by the repository owner)
1. Sign in to Cloudflare and create a Pages project named `li-system-preview`. Use Direct Upload (the GitHub Actions workflow uploads the static folder), not a whole-repository build.
2. In GitHub repository Settings > Secrets and variables > Actions, create repository secrets `CLOUDFLARE_API_TOKEN` (Cloudflare API token scoped to the account's Pages edit permission) and `CLOUDFLARE_ACCOUNT_ID`. Never commit or share token values.
3. Approve the `website-preview` GitHub Actions environment if protection rules require it.
4. Merge the deployment PR to main, then use Actions > Deploy public website to Cloudflare Pages > Run workflow.
5. Read the **actual** successful deployment URL from the workflow output or Cloudflare Pages dashboard; expected project subdomain is `li-system-preview.pages.dev` if assigned. Do not advertise it as live until deployment succeeds.

The deployment action requires GitHub Actions secrets. Without account authorization it will fail closed, and the assistant cannot enable the Cloudflare account on your behalf.

## Operational notes
- Pages preview is a public marketing website; no auth or PHI.
- Bootstrap CSS currently comes from jsDelivr. For production, self-host a reviewed/pinned copy and remove the CDN from CSP.
- `_headers` defines basic security headers; confirm Cloudflare serves them on the deployed site.
- GitHub Pages workflow is a separate alternative and should be disabled if unused.
- Windows, iOS and Android buttons remain disabled until verified official releases are available.
