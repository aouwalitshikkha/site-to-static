# History

The **History** tab lists every stored export and every publication the plugin keeps for your deployment targets.

![The History tab](../images/history.png)

*History: the stored exports with ZIP and Restore actions, and the publication list with LIVE/SUPERSEDED states and Rollback.*

## All exports

The top card shows the stored builds, newest first. The line above the table explains the retention rule: for example *4 exports are stored. The 5 newest are kept; change that under Settings > Retention.* (`keep_exports`, 1–50; the active snapshot and the changed-only baseline are always kept).

| Column | Meaning |
|---|---|
| EXPORT | The job id, for example `#29cb7177`. |
| FINISHED | Finish date and time. |
| MODE | **Full** or **Changed** (changed-only). |
| PAGES | Done and failed counts. |
| SIZE | Export folder size on disk. |
| STATUS | **DONE**, **ACTIVE** for a restored snapshot, **PAUSED** or **CANCELLED**. |
| ACTIONS | **ZIP** and **Restore**. The Export tab has the full action set: Verify, Audit, CSV, JSON and Delete. |

Buttons on the card:

- **Run an export** — opens the Export tab.
- **Go to export** — the same shortcut in the page header.
- **Restore** — makes an older build the active snapshot (used by Static mode and Deploy) without crawling. When an older build is active a **Use newest export** button is shown to undo it.

## All publications

The bottom card lists deployment history across every enabled target, newest first. The line above the table states how many publications are kept (`publications_keep`, default 10).

| Column | Meaning |
|---|---|
| PUBLISHED | When the deployment finished. |
| HOST | The target: **GitHub**, **Cloudflare Pages**, **Netlify** or **Generic REST**. |
| EXPORT | The job id that was published. |
| REFERENCE | The provider's identifier: a commit SHA for GitHub, a deployment id for Cloudflare Pages, a deploy id for Netlify. |
| STATUS | **LIVE** for the current publication of that target, **SUPERSEDED** for older ones. |
| ACTION | **Rollback** for a superseded publication; `—` for the live one. |

- **Rollback** re-publishes that export on the same target: GitHub creates a forward commit whose tree is the old export (or re-pushes the files when no tree was stored), Cloudflare Pages uses its deployment rollback or re-uploads, Netlify restores the previous deploy.
- **Deployment settings** opens the Deploy tab.
- A failed deployment does not appear as a publication, but its error is shown on the job and in the Deploy screen.

## When to use it

- Find and download an earlier build.
- Roll back to the exact export that worked.
- Check which build is currently live on each host before deploying again.
