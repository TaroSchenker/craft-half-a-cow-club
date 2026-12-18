# Release Notes for Half a Cow Club Beef Calculator

## 1.0.1 - 2026-12-18

### Changed
- `extra.developer` and `extra.developerUrl` in `composer.json` now name the publishing Craft Console organization (Known by One, https://knownbyone.com), as the Plugin Store requires. No code changes.

## 1.0.0 - 2026-12-15

### Added
- Initial release supporting Craft CMS `^4.4.0` and Craft CMS `^5.0.0`.
- Added `craft.halfACowClub` Twig variable with `yield(shareSize, options)`, `freezerSpace(packagedLbs)`, `compareShares(options)`, `primalCuts()`, and `widget(options)`.
- Added `{{ halfACowClubWidget(options) }}` Twig function rendering a 100% standalone, responsive Bulk Beef Share & Freezer Space Calculator with light (`#FAF6F0` / `#2D4A3E`) and dark ranch themes and zero external dependencies.
