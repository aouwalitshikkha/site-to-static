# Aouwal Static Site Export — documentation

Documentation website for the **Aouwal Static Site Export – Static Site Generator** WordPress plugin, built with MkDocs and hosted on Read the Docs Community.

**Published at: https://aouwal-static-site-export.readthedocs.io/**

## Structure

```
.readthedocs.yaml    # Read the Docs build config (MkDocs + requirements)
mkdocs.yml           # site config (readthedocs theme) and navigation
requirements.txt     # mkdocs<2
docs/
  index.md           # home: overview, requirements, install, first export
  release-notes.md   # what changed in each plugin release (current: 2.5.0)
  screens/           # one page per plugin screen
    overview.md
    export.md
    compare.md
    log.md
    history.md
    settings.md
    deploy.md
    diagnostics.md
    help.md
  guides/            # export lifecycle, changed-only exports, static mode,
                     # automatic exports, WP-CLI, REST API, deployment APIs,
                     # generated files, content processing (incl. SEO plugin
                     # tags), network & security, hooks & filters, compatibility,
                     # compatibility report, troubleshooting, FAQ, data &
                     # uninstall, developer guide
  images/            # screenshots used by the pages
```

## Build locally

```bash
pip install -r requirements.txt
mkdocs serve
```

## Adding a page

1. Create a Markdown file under `docs/` (for example `docs/guides/new-topic.md`).
2. Add it to `nav` in `mkdocs.yml`.
3. For images, put the PNG in `docs/images/` and reference it relative to the page:

   ```markdown
   ![The Export tab](images/export.png)          # from docs/screens/overview.md
   ![Settings → Network](../images/settings-network.png)   # from docs/guides/...
   ```

   Screenshots are cropped to the plugin UI (no WordPress admin chrome). Capture replacements at about 1440 px wide and overwrite the PNG with the same name.

## Publishing

Push to `main` of this repository. The Read the Docs Community project **aouwal-static-site-export** is connected to this repository through the Read the Docs GitHub App and rebuilds the `latest` version automatically. You can also click **Rebuild** on the build page in the Read the Docs dashboard.

The same sources live in the plugin repository under `readthedocs/` and are excluded from the plugin ZIP.
