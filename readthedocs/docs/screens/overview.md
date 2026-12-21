# Overview

The **Overview** tab is the landing screen. It answers "what is the state of my static site right now?" in one look: the last export, which build is active, whether exports are scheduled, whether Static mode is on, how many deploy targets are ready and how many builds are stored.

![The Overview tab of Aouwal Static Site Export](../images/overview.png)

*The Overview tab: header with the plugin status pill, the tab navigation, the six status cards, and the Build and Publish cards.*

## Header and tabs

| Element | What it is |
|---|---|
| Title and author | **Aouwal Static Site Export – Static Site Generator**, by Abdul Aouwal. |
| Status pill | The current state of the plugin: **Ready**, **Exporting**, **Paused**, **Cancelled** or **Done**. It reflects the newest job. |
| Site link | Opens the plugin's website (`abdulaouwal.com`). |
| Tabs | **Overview**, **Export**, **Compare**, **Log**, **History**, **Settings**, **Deploy**, **Diagnostics**, **Help**. |
| Go to export | Shortcut to the Export tab (the most used screen). |

## Cards

### Current status — Last export

The most recent finished or running export: date and time, **number of pages**, **size on disk**, and **failed items**. The pill in the corner shows the same status as the header (**Ready** when the last export completed cleanly).

Buttons:

- **Open export controls** — jumps to the Export tab.
- **Download ZIP** — downloads the ZIP of the latest export.
- **Settings** — opens the Settings tab.

If the last export had failures, the count is shown here and the detail is on the Export screen under **Crawl health**.

### Active snapshot

Shows which build Static mode and Deploy currently use: here **Newest finished export**, meaning nobody restored an older build. When an older export is restored this card names it, with a **Use newest export** action on the Export/History screens.

**Open export history** opens the list of stored exports.

### Next run

The scheduled-export state. With automatic exports off it reads **Not scheduled** and *Automatic exports are off.* Configure it under **Settings → Automatic exports** (`publish`, `hourly`, `twicedaily`, `daily` or a custom interval in hours).

### Static mode

Whether WordPress serves the exported files to visitors instead of rendering pages dynamically. **Off** means *WordPress renders every request.* When on, the card shows the freshness TTL and a link to the Static mode settings.

### Deployment

How many deployment targets are enabled and ready, for example **1 target ready**, with a link to the Deploy settings. Targets are off by default; configure them on the **Deploy** tab.

### Stored exports

How many exports are kept on disk, for example **4**, with the retention rule: the newest builds are kept up to the retention limit (`keep_exports`, default 5), plus the active snapshot and the changed-only baseline. Old builds can be removed from **History**.

### Build — Export

A shortcut card describing the current run mode and batch size: **Full export** and *Runs on demand, crawling 5 URLs per request.* for the defaults. It links to the Export tab where you start a run.

### Publish — Deploy

A shortcut card for the first enabled target, for example *Ready to publish to Cloudflare Pages.* with **Deploy now** (reveals one **Deploy to …** button per ready host) and **Host settings** (opens the Deploy tab). Deploying from this panel shows the same progress bar, completion or failure message and per-target result list as the Deploy tab.

## Common tasks from this screen

- **Start a build** → *Go to export* or the **Export** card.
- **Fetch the build** → *Download ZIP*.
- **Publish it** → *Deploy now* in the Publish card.
- **Change what is exported** → *Settings*.
- **Schedule or switch Static mode** → the Next run and Static mode cards describe their state; configure both in Settings.
