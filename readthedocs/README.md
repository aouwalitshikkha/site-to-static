# Read the Docs site

This folder is the documentation website sources, kept in sync with the dedicated documentation repository **aouwalitshikkha/aouwal-static-site-export-docs** that Read the Docs builds from.

**Published at: https://aouwal-static-site-export.readthedocs.io/**

```
readthedocs/
  mkdocs.yml          # site config (readthedocs theme) and navigation
  requirements.txt    # mkdocs<2
  docs/
    index.md          # home: overview, requirements, install, first export
    screens/          # one page per plugin screen
      overview.md ... help.md
    guides/           # export lifecycle, changed-only, static mode, automation,
                      # CLI, REST API, deployment APIs, generated files,
                      # content processing, network & security, hooks,
                      # compatibility, troubleshooting, FAQ, data, developer guide
    images/           # screenshots used by the pages
```

The repository root has `.readthedocs.yaml`, which points Read the Docs at this folder. Both `readthedocs/` and `.readthedocs.yaml` are export-ignored, so they never enter the plugin ZIP.

## Build locally

```bash
pip install -r readthedocs/requirements.txt
mkdocs serve -f readthedocs/mkdocs.yml
```
