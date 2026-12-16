# Read the Docs site

This folder is only the documentation website. It is independent of the plugin code and is excluded from the plugin ZIP.

```
readthedocs/
  mkdocs.yml          # site config (readthedocs theme) and navigation
  requirements.txt    # mkdocs<2
  docs/
    index.md          # home: overview, requirements, install, first export
    screens/          # one page per plugin screen
      overview.md
      export.md
      compare.md
      log.md
      history.md
      settings.md
      deploy.md
      diagnostics.md
      help.md
    images/           # screenshots used by the screen pages
```

## Build locally

```bash
pip install -r readthedocs/requirements.txt
mkdocs serve -f readthedocs/mkdocs.yml
```

## Connect Read the Docs

The repository root has `.readthedocs.yaml`, which points Read the Docs at this folder:

```yaml
mkdocs:
  configuration: readthedocs/mkdocs.yml
python:
  install:
    - requirements: readthedocs/requirements.txt
```

Import the repository on Read the Docs, pick the branch, and the build uses the `readthedocs` theme.

## Images

Screenshots live in `docs/images/` and are referenced relatively from the pages, for example:

```markdown
![The Export tab](../images/export.png)
```

They are cropped to the plugin UI (no WordPress admin chrome). To replace one, capture the same screen at about 1440 px wide and overwrite the PNG with the same name.
