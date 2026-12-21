# Compare

The **Compare** tab shows what changed between two finished exports and opens the same page from both side by side in the browser, before you publish either one.

![Compare files](../images/compare.png)

*Choosing two builds and listing file changes: Added, Changed with old and new size, Deleted.*

## Choose two finished exports

| Control | What it does |
|---|---|
| **Export A** | The base build (newest by default). |
| **Export B** | The build to compare it with (the next one by default). |
| **Page** | The page to open in the preview, for example `index.html` or `about/index.html`. It suggests the pages found in the build. |
| **Width** | Preview viewport: **Desktop (1280)**, **Tablet (782)** or **Mobile (390)**. |
| **Compare files** | Lists file differences below. |
| **Preview side by side** | Opens the chosen page from both builds in two frames. |
| **Download JSON / Download CSV** | The comparison report as a file, once a comparison has run. |
| **Go to export** | Shortcut back to the Export tab. |

The note in the card explains that the side-by-side preview works on any host; a pixel screenshot diff would need a headless browser on the server and is not bundled.

## File changes

After **Compare files**, the **File changes** card shows:

- **Added: N · Changed: N · Deleted: N**.
- A **Changed** table with the path and the size before and after (`87265 → 88634`).
- An **Added** table and a **Deleted** table when those are not empty.

Paths are export-relative (`404.html`, `about/index.html`, `category/.../index.html`).

## Side-by-side preview

![Side-by-side preview](../images/compare-preview.png)

*The preview frames with the export labels, Sync scroll and Overlay toggles, and the page rendered at the chosen width.*

- Each frame is labelled with its export id and timestamp (`A: #29cb7177 — 2026-12-15 12:18:41`).
- **Sync scroll** (on by default) scrolls both frames together, so a layout change at the same scroll position is obvious.
- **Overlay** stacks the two frames so differences line up.
- Changing **Width** re-renders both frames at the selected viewport size.
- If a page exists in one build but not the other, its frame reports `That file is not part of this export.` instead of a generic error.

## When to use it

- Before deploying: compare the candidate build with the one currently live.
- After a settings or theme change: confirm only the pages you expected were rewritten.
- After a retry: see which assets changed between the failed and the repaired build.
