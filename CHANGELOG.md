# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [3.0.0] - 2026.12.07

### Added

- Added `TemplateRecursionException`, thrown when files or sections are nested deeper than the new
`Veil::MAX_DEPTH` constant (`50`), such as a file which includes itself.
- Sections may place other sections.
- Added `setMarkdownConverter()` and `setHtmlMin()` methods, to configure Markdown conversion
(including `@markdown` tags) and minification (including the `$minify` parameter of `getHtml()` and `getView()`).
- Added optional `$minify` parameter to `markdown()`.
- Added PHPUnit tests, PHPStan analysis and a GitHub Actions workflow.

### Changed

- Updated minimum PHP version to `8.4`.
- Data values (`{{key}}`) are inserted last, and the result is never compiled again.
- Sections are stored per render instead of statically, so they are no longer shared between renders or instances.
- A data key exists if it has a non-`null` value, consistently across all conditional data blocks and default values.
Keys whose value is an array now exist for `@hasAnyData` and `@hasAllData`.
- File paths, section names and injectable types are limited to letters, numbers, `_`, `-`, `.` and (for paths) `/`,
so a tag ends at the first other character, such as `<`.
- An `@inject` tag for a type with no content is removed.
- Injectables with equal priority are injected in the order they were added.
- `inject()` throws an `InvalidArgumentException` for an invalid type.
- The constructor's `$options` parameter is optional, is validated, and removes any trailing slash from `base_path`.
- Each file is loaded once per render.
- `FileNotFoundException` messages contain the path relative to the base path instead of the full path.
- Updated `bayfrontmedia/php-sanitize` to `^3.0`.
- `markdown()` and `@markdown` tags use `league/commonmark` instead of `erusev/parsedown`.
By default, raw HTML and unsafe links (such as `javascript:`) are removed from the output.
To allow raw HTML in trusted Markdown, set a converter with `html_input` set to `allow` using `setMarkdownConverter()`.
If the converter throws an exception, the original Markdown is returned escaped.
- `minify()` uses `voku/html-min` instead of `pfaciana/tiny-html-minifier`.
Minified output may differ, for example by leaving out attribute quotes. Optional closing tags (such as `</body>`) are kept.

### Removed

- Removed dependencies on `bayfrontmedia/php-array-helpers`, `erusev/parsedown` and `pfaciana/tiny-html-minifier`.

### Fixed

- Fixed included file content containing `$` or `\` (such as `$100`) being corrupted.
- Fixed tags for files or sections with similar names (such as `nav` and `nav-mobile`) replacing each other.
- Fixed `{{key||default}}` not finding the key with `!`, and `@dataEquals` warning on array values.
- Fixed `@section` and conditional data blocks not working with `\r\n` line endings.
- Fixed output buffers left open when a view throws an exception.

### Security

- Fixed `{{key||default}}` outputting unescaped values.
- Fixed data values being compiled as template tags (for example, `@use:` or `{{!key}}` in user input).
- Fixed `@use`, `@markdown` and `getView()` allowing paths containing `..`.
- Fixed sections leaking between renders, including between users in long-running processes.
- URLs injected with the `css` and `js` types are escaped.

## [2.2.0]- 2026.01.18

### Added

- Added template tags:
    - `@hasData`
    - `@hasAnyData`
    - `@hasAllData`
    - `@dataEquals`
    - `@dataNotEquals`

### Changed

- Updated dependencies
- General code cleanup

## [2.1.2]- 2024.12.23

### Added

- Tested up to PHP v8.4.
- Updated GitHub issue templates.

## [2.1.1]- 2023.07.27

### Changed

- Updated order template tags are processed to ensure comments are removed first.
- Updated template tags for `$data` array with default value to check if exists on array before returning string.
- Minor code cleanup.

## [2.1.0]- 2023.04.05

### Changed

- Updated `$data` array available in views to not be in dot notation.

## [2.0.0]- 2023.01.26

### Added

- Added support for PHP 8.

## [1.4.0]- 2022.01.24

### Added

- Added support for `@section` and `@place` template tags.

## [1.3.1]- 2021.09.13

### Fixed

- Fixed bug where template tags were breaking when more than one per line.

## [1.3.0]- 2021.03.13

### Added

- Added new template tag to replace with default string if not existing.

### Fixed

- Fixed bug with sort order of injectables by updating `php-array-helpers` vendor library.

## [1.2.1] - 2020.11.27

### Changed

- Updated `README` and vendor libraries.

## [1.2.0] - 2020.09.04

### Added

- Added `getBasePath` and `setBasePath` methods.

## [1.1.0] - 2020.08.21

### Added

- Added `@markdown:` template tag

## [1.0.0] - 2020.08.17

### Added

- Initial release.