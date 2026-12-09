# Run the laboratory Postmark Sandbox test from a mobile browser

This is a one-run verification, not a deployment. It checks only PR #65
candidate `467e016c6f04850e8bd2d96fcc657ac98ccb982f` and Sandbox server
`21355188`. Independently review the workflow and the pinned candidate
before permitting use of a token. If #65 changes, do not reuse the result
for the new revision; review an updated revision pin separately.

1. After this workflow is reviewed and merged to protected `main`, use
   the repository's **Settings → Environments** in a signed-in web
   browser (desktop-site mode if the mobile layout hides Settings).
   Create `li-postmark-sandbox`, select **Selected branches and tags**,
   allow only the `main` branch, and require a qualified reviewer. Do
   not enable pull request or tag refs. Verify these settings before
   putting a token in the environment.
2. In that environment, enter a verified From address as
   `LI_POSTMARK_SANDBOX_FROM` under Environment variables. Create a
   dedicated temporary token on the authorized Postmark **Sandbox**
   server, then enter it directly under **Environment secrets** as
   `LI_POSTMARK_SANDBOX_SERVER_TOKEN`. Never enter a Live or account
   token, a repository-wide secret, a workflow input or a chat message.
3. In **Actions → Laboratory Postmark Sandbox**, choose protected
   `main`, select the one-message confirmation and dispatch once. An
   authorized independent reviewer should approve the protected job
   only after verifying the exact pinned source, selected environment
   and server. This job does not use a production endpoint or recipient.
4. Record the result, remove the environment secret and revoke the
   temporary Postmark token whether the test succeeded or failed. An
   uncertain result must be reconciled in the Sandbox activity before
   any new manually authorized attempt. Do not use **Re-run jobs**
   while the token is still present. Record the run link, not token,
   sender, headers, message contents or fixture proof.

No worktree artifact is uploaded. The opt-in provider step checks the
exact Sandbox identity and outbound webhook boundary before it can send
once to the fixed blackhole address. A successful run is evidence of the
Sandbox round trip only, not delivery to a real inbox or authorization
to merge the application or publish it.

## Read-only follow-up to an unverified attempt

On 2026-12-08 the provider round-trip job failed with its generic unverified
message. The observed stream activity did not show a new registration
rehearsal. That does not identify which check failed. Do not rerun the
send workflow based on this evidence.

After independent review, the separate **Laboratory Postmark preflight
(read only)** workflow can use a dedicated temporary Sandbox server token
in the same protected environment. Verify that `main` is the only branch,
the reviewer is independent and admin bypass is off. Use protected
`main` and the verify-connection flag, not the send workflow. No sender
variable is needed for these checks. The fixture makes only two fixed GET
requests and reports fixed diagnostic codes without addresses, tokens or
provider response bodies. It verifies the token works for this particular
Sandbox server and checks the outbound-hook boundary. It does not check
sender authorization or verify a send. Remove the temporary secret and
revoke the temporary token after the result.
