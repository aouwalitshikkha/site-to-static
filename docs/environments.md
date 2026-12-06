# Staging and production environments

Environments keep staging and production builds apart on one WordPress install. They are off by default.

## What is separate

| Area | Behaviour |
|---|---|
| Public URL | The staging profile uses its own base URL for `sitemap.xml`, `llms.txt` and absolute links. |
| Crawl origin | Staging can crawl through a different origin. |
| Network | Timeout, delay, retries, TLS mode and CA bundle. |
| Auth | HTTP Basic Auth user and password, encrypted at rest. |
| Static mode | Whether staging serves the last staging export, and its maximum age. |
| Deployment targets | A separate option, so tokens and enabled targets never cross. |
| Jobs | Every build records its environment. |

Everything else is shared: post types, archives, assets, URL rules, redirects, comments, minification, gzip, retention and schedules.

## Enable and switch

Settings > Staging and production:

1. Tick **Use staging and production profiles**.
2. Pick the **Active environment** and save.

The first time environments are enabled, the staging profile is seeded from the current production values, so switching changes nothing until you edit staging. The header on every plugin screen then shows a Production/Staging switch.

While Staging is active:

- Settings fields for the public URL, crawl origin, network, auth and Static mode edit **staging** values. Production values are untouched.
- The Deploy tab reads and writes **staging** deployment targets.
- The Export screen, latest build card and Static mode use **staging** builds.
- History still lists both environments with a badge, so nothing disappears.

Switch to Production to edit production values. Turning environments off forces Production and leaves the staging profile stored for later.

## Deployment isolation

Production keeps the historical `aouwal_deploy` option. Staging uses `aouwal_deploy_staging`, which starts with every target off and no credentials.

A deployment also checks the build environment:

- A staging build cannot be deployed while Production is active.
- A production build cannot be deployed while Staging is active.

The response names the build environment and asks you to switch or promote. Automatic deployment after an export always runs in the environment that produced the build.

## Promote a staging build

When Staging is active and a finished staging build exists, the Export screen shows **Promote to production**:

- **Promote build** copies the page tree, the ZIP and the queue rows to a new production job. There is no new crawl.
- **Promote and deploy** does the same, then deploys to every enabled production target.

Promotion also:

- removes the staging noindex marker and meta tag from every HTML file;
- replaces the staging public URL with the production public URL in HTML, XML, JSON, TXT, CSS and JS files, so a promoted sitemap never points at the staging host;
- rebuilds the ZIP from the cleaned tree;
- records `promoted_from` on the new job.

Deleting the staging build afterwards does not affect the promoted copy.

## Staging noindex

With **Staging noindex** on (the default), every page of a staging export gets:

```html
<!-- aouwal-staging -->
<meta name="robots" content="noindex, nofollow" />
```

The marker is removed during promotion. Production builds never receive it.

## Backward compatibility

- Environments are off by default and the active environment is Production.
- Jobs created before this feature have no environment and are treated as Production.
- Production keeps using `aouwal_deploy` and `aouwal_settings`; no migration is needed.
- The changed-only signature includes the active environment and the environment-scoped values, so switching environment triggers a full rebuild instead of reusing the other environment's pages.

## Limitations

- One export lock covers both environments, so two crawls never run at once.
- Assets are fetched once per build. Switching environment does not re-download assets from the other environment.
- The WordPress install, database and users are shared. This is configuration isolation, not a second site.
