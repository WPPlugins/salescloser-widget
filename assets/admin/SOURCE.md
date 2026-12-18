# The bundled store admin

The files in this folder are the built shared store admin of SalesCloser's dashboard: one Vue
application (`resources/js/shopify/app.js` and its host adapters in `resources/js/store-admin/`)
that the Shopify app also runs. They are built here, not loaded from another server.

- Source: https://github.com/wishpond-dev/salescloser-dashboard
- Source commit: see `build-info.json` (`source_sha`)
- Build: `scripts/build-admin-bundle.sh <salescloser-dashboard checkout>` (in this plugin's
  repository, next to `build-zip.sh`)
- Licence: GPL-2.0-or-later, the same as this plugin

`manifest.json` names the entry script, its stylesheet and the chunks the entry loads lazily; the
plugin page reads it. `build-info.json` records the commit the bundle was built from and the
SHA-256 of each file.
