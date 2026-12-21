# Deploy

The **Deploy** tab pushes the finished export to a hosting provider and keeps the publication history for rollback. Targets are off by default, so nothing is sent anywhere until you enable one, test the connection and save a token.

![The Deploy tab](../images/deploy.png)

*The Deploy tab: the latest build, the five deployment targets and the planned hosts.*

## Your last export

The **Latest build** card shows the export that will be published:

- **READY TO DEPLOY** pill.
- **Download export ZIP** and the job id (`29cb717713bde878a30b`).

If no build exists yet the card points you to the Export tab.

## Deployment targets

Each target has a card with its state (**OFF** or **ENABLED**), a **Configure** button, and, when it is ready, a **Deploy** button and its **Last deploy** result.

| Target | What it publishes | Notes |
|---|---|---|
| **GitHub** | Pushes only files whose git blob SHA changed, one commit per deployment, creates the branch if missing. | Fine-grained or classic token with contents read/write; optional repository path, pruning and auto-deploy. |
| **Cloudflare Pages** | Direct upload: hashes files, uploads only missing assets, creates a multipart deployment. | Account ID, project, branch, message, API token; optional zone ID and cache purge. Git-connected projects are refused. |
| **Netlify** | Sends a file manifest with SHA1 hashes, uploads only the required files, then publishes atomically. | Site ID and personal access token. |
| **Generic REST API** | Sends a JSON manifest, the finished ZIP or a custom JSON body to your endpoint. | For custom hosting or CI pipelines. |
| **Webhooks** | Sends a signed JSON event (`X-Aouwal-Signature: sha256=…`) when an export or deployment changes state. | One or more endpoints, chosen events, optional custom headers, timeout and retries. |

The **Last deploy** block on an enabled target shows the provider's message (for example *Deployed 0 file(s) to Cloudflare Pages project … 27 unchanged. <deployment URL>*) and links to the commit/deployment when the provider returned an id. A warning from a follow-up step, such as a cache-purge authentication error, is appended to the same message.

### Deployment progress and result

When you press **Deploy** and confirm, a **Deploying** card appears with a progress bar and a live status line. The screen polls the server while the deployment request is still running, so you can see:

- **Starting deployment to GitHub…** and **Scanning export files…**;
- **Comparing the export with GitHub…**;
- **Uploading changes to GitHub: N of M files…** (the bar advances as files are uploaded);
- **Creating the GitHub tree…**, **Creating the commit and updating the branch…**;
- the same kind of stages for Cloudflare Pages and Netlify (for example *Uploading files to Netlify: N of M…* and *Waiting for Netlify to finish processing…*).

When the request finishes:

- **Deployment complete** turns the bar green with a ✓ row per target, the provider message (files pushed, commit hash, deployment URL) and a **View commit** link.
- **Deployment failed** turns the bar red with a ✗ row and the provider's error text (for example `Bad credentials`). A rejected token also updates the target's status pill immediately; no reload is needed.
- The same progress panel and result list are used on the main Deploy tab, on a target's configuration screen and in the **Deploy now** panel on the Overview tab.
- Reloading the page shows the same result in the target's **Last deploy** line.

### Configuring a target

Press **Configure …** to open the target's screen:

- **GitHub**: username or organisation, repository (loaded from the token), branch, optional path, token, prune toggle, auto-deploy toggle. **Check connection** verifies read and write access and lists repositories.
- **Cloudflare Pages**: account ID, project (loaded from the API), branch, message, API token, optional zone ID and purge toggle, auto-deploy.
- **Netlify**: site, token, auto-deploy. **Check connection** reads the site.
- **Generic REST**: endpoint URL, method, headers, body template, optional ZIP upload.
- **Webhooks**: endpoint URL, method, events, signing secret, custom headers, timeout and retries.

Tokens are stored encrypted, never displayed again (the field shows `Saved`), and never written to the export, the log or a job. A rejected token is shown with the provider's error text, without echoing the token. Leave the token blank to keep the saved one; tick **Clear** to remove it.

## Planned hosts

The **More hosts, coming soon** section lists targets that are not available yet (Amazon S3, Amazon CloudFront, Cloudflare R2, Bunny Storage, Vercel, SFTP). Their buttons are disabled and no credentials are accepted.

## Publications and rollback

Every successful deployment is a publication. Open **History → All publications** (or **Deployment settings** here) to see:

- **LIVE** for the current publication of a target, **SUPERSEDED** for older ones.
- **Rollback** on a superseded publication restores that export on the same target: GitHub creates a forward commit whose tree is the old export (or re-pushes the files when no tree was stored), Cloudflare Pages uses its deployment rollback or re-uploads, Netlify restores the previous deploy.
- A failed deployment never deletes the local ZIP, and its error is shown on the job.

## Common tasks

- **Publish the latest build** → **Deploy** on an enabled target, or **Deploy all enabled** if shown.
- **Add a host** → **Configure …**, check the connection, save, then deploy.
- **Roll back** → **History → All publications → Rollback**.
- **Notify an external service** → **Configure webhooks**.
