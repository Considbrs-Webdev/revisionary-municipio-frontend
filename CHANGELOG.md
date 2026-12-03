# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0] - 2026-12-03

### Added

- A suggestion now remembers the page it was started from. When a revisor clicks the pencil on a module, the page they were viewing is saved with the revision.
- New e-mail tags `{source_title}` and `{source_url}` insert the title of, and a link to, that page. If the page is unknown (for example when a page was edited directly) they refer to the revised page itself.
- The default "new suggestion" e-mail now includes a line saying which page the suggestion was made on. Templates already saved on the settings page are not changed; add the new tags to them manually.
- New column "Made on page" in the revisions queue, placed after "Published post", linking to the page the suggestion was made from.

## [1.4.1] - 2026-11-29

### Changed

- On the "E-mail notifications" settings page the list of available tags is now a panel to the right that stays visible while scrolling, with a short description for each tag. On narrow screens it is shown above the templates.

## [1.4.0] - 2026-11-29

### Added

- New settings page "E-mail notifications" under Revisions, where administrators can edit the subject and text of the e-mail sent to editors when a revision is submitted and the e-mail sent to the revisor when a revision is approved. Tags such as `{page_title}`, `{published_url}`, `{preview_url}` and `{edit_url}` insert the page title and links, and can be clicked to insert them into the text.

### Changed

- These two notification e-mails are now sent as HTML, with links in the text, and default to a Swedish text on Swedish sites.

## [1.3.1] - 2026-11-29

### Changed

- Revisors no longer see the "Content / Modules" tabs when editing a page in wp-admin.
- Revisors can no longer open the Modularity modules editor (`options.php?page=modularity-editor`); they get an "access denied" message instead. Modules are still changed through the pencils on the front end.

## [1.3.0] - 2026-11-26

### Changed

- Revisors see fewer page settings in wp-admin. These are now hidden: display settings, navigation settings, feedback forwarding, customer feedback and its summary, search settings, featured image, page attributes, SEO settings and the screen reader language. Their values are kept unchanged when a suggestion is saved.

## [1.2.0] - 2026-11-26

### Changed

- The plugin is now named "Revisionary Municipio Frontend", matching the package and repository name.
- The text domain is now `revisionary-municipio-frontend` (the plugin slug and package name).
- Source strings are now in English, with a complete Swedish (`sv_SE`) translation in `languages/`, including the plugin name and description. Swedish sites see the same texts as before.

## [1.1.0] - 2026-11-26

### Changed

- The package is now a regular WordPress plugin (`type: wordpress-plugin`) instead of a must-use plugin. It installs into `wp-content/plugins/revisionary-municipio-frontend/` and must be activated (per site or network-wide). The main file is renamed to `revisionary-municipio-frontend.php`.
- Added the `Requires Plugins: revisionary` header, so WordPress requires Revisionary to be active before this plugin can be activated.

## [1.0.2] - 2026-11-26

### Changed

- The package is renamed to `considbrs-webdev/revisionary-municipio-frontend` and the repository has moved to `Considbrs-Webdev/revisionary-municipio-frontend`. Use this name when requiring the package. The install directory is unchanged (`wp-content/mu-plugins/wpmu-revisor-frontend/`).
- The package is now licensed under the MIT license.
- The README describes how to require the package from a site's `composer.local.json`.

## [1.0.1] - 2026-11-20

### Changed

- The Composer package now requires Revisionary (`wpackagist-plugin/revisionary` `^4.0`). The consuming project must add the WPackagist repository; see the README.

## [1.0.0] - 2026-11-20

### Added

- After a revisor submits a suggestion they are sent back to the page they came from, with a green confirmation banner. For modules, this is the page the module was edited from.
- A "Tillbaka till sidan" (back to the page) button at the top of wp-admin for revisors.
- Submitted suggestions that are waiting for review are clearly indicated: a yellow status button and a yellow top border on the page, and a struck-through pencil on modules.
- A yellow bar on pages where the revisor has unsent changes, with links to continue the suggestion and to preview it.
- A plain-language notice on the revision edit screen (saving is not enough, the suggestion must be submitted) and a link to preview the suggestion.
- The `revisionary_modularity_after_submit_url` filter to control where a revisor is sent after submitting.

### Changed

- The plugin is now split into classes with PSR-4 autoloading (`WpmuRevisorFrontend\` in `src/`), with a Composer package definition.
- Revisionary's jargon is replaced for revisors: "Utkast – ännu inte skickat" and "Skicka för granskning".
- Spacer modules (`mod-spacer`) no longer get a pencil.
