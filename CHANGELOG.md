# Release Notes for Faro SEO

## 2.0.0-beta.2 - 2026-12-26 [CRITICAL]

### Security
- A title or description printed in a template with `{{ entry.seo.title }}` or `{{ entry.seo.description }}` is now escaped. Before, HTML or a script typed in an SEO text or an entry title could reach the page as live code. The tags Faro writes in the page's `<head>` were always escaped.
- Accepting a suggested fix for a broken link now also needs the "Manage redirects" permission, because it adds a redirect. Without it, the page shows the suggestion only.
- The "Broken links this week" widget checks its permission each time it's shown.

### Added
- `entry.seo.plainTitle` and `entry.seo.plainDescription`, the unescaped texts, for joining with other texts in a template.

### Changed
- The move from Ether SEO is tested with its version 5.0.1.

## 2.0.0-beta.1 - 2026-11-24

### Changed
- Runs on Craft CMS 6 beta (PHP 8.5). Everything in 1.x works the same, including the move from Ether SEO.
- Includes every fix in 1.0.1.

## 1.0.1 - 2026-11-23

### Changed
- Two editions to match the Plugin Store: Lite, free and fully useful, and Pro.
- Imports and the move from Ether are for admins only, and CSV files are capped at 10 MB.

### Added
- A warning when the web root has its own robots.txt file, which hides the one Faro writes.

### Fixed
- Running the move from Ether a second time keeps the Facebook App ID, X handle and robots.txt it moved the first time.
- Share texts set from code with a title and social values are no longer mistaken for Ether SEO values.
- The Titles settings page no longer fails when the site name is left empty.
- Sections created after install now join the sitemap without saving settings again.
- The staging warning shows the environment name instead of a placeholder.
- Warnings now appear on every Faro page, including ones loaded in the background.

## 1.0.0 - 2026-11-21

### Added
- SEO field with a live Google preview, length bars, a focus keyword and simple checks with a fix for each.
- Share images and text for Facebook, X and LinkedIn, with previews.
- Titles and descriptions that fall back to your own fields, so every page has them.
- XML sitemaps, robots.txt, canonical URLs, robots settings per page and language alternates.
- Structured data for the site, the organisation and breadcrumbs, and `craft.schema` for your own.
- Redirects per site: exact, starts with, or pattern, with 301, 302, 307, 308 and 410, CSV import and export.
- Staging sites tell search engines to stay away, and the control panel shows a warning.
- Move from Ether SEO: every SEO field value, setting, redirect and sitemap setting in one go, with a dry run and a report. The old `craft.seo` calls and `{% hook 'seo' %}` keep working.
- Optional IndexNow.
- GraphQL `faroMeta` query.
- Pro: broken links with suggested fixes, from real visits, with no IP address stored.
- Pro: bots kept in their own tab.
- Pro: redirect health, with chains fixed in one click, loops stopped, and broken or unused redirects listed.
- Pro: import from Retour, Sprout Redirects and Redirect Manager, and a redirect when a page's address changes.
- English and Spanish.
