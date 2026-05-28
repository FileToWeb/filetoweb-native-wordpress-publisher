# FileToWeb Native WordPress Publisher

Optional WordPress add-on for the FileToWeb Integration plugin.

The core FileToWeb plugin syncs PDFs, converts them to FileToWeb HTML, and can replace public PDF links with the FileToWeb HTML URL when ready. This add-on adds the reviewed native WordPress publishing layer:

- request a native `wordpress_siteorigin` export for a ready FileToWeb document
- create or update an editable draft WordPress page
- import remote image assets into the WordPress media library when possible
- store SiteOrigin Page Builder `_panels_data`
- require admin review, publish, and explicit approval before native replacement
- override ready FileToWeb URLs through `filetoweb_integration_ready_replacement_url`

## Requirements

- WordPress with the FileToWeb Integration plugin active
- A configured FileToWeb API key
- PHP 7.4+
- SiteOrigin Page Builder is recommended; generated pages include fallback HTML content if SiteOrigin is unavailable

## Filters

- `filetoweb_native_layout_catalog` changes the FileToWeb native export layout catalog. Default: `deptofcivicthings_v1`.
- `filetoweb_native_layout_options` changes the admin layout selector options.
- `filetoweb_native_auto_generate_ready_page` enables/disables automatic draft generation when FileToWeb reports ready. Default: enabled.
- `filetoweb_native_manage_capability` changes the capability required for native generation/approval. Default: `manage_options`.
