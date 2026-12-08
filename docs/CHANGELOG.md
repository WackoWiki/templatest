# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

The **template syntax**, the **public API** and the **logic** of the engine are a
contract. They are not changed by this release. Everything listed below is either a
toolchain change, a crash fix on modern PHP versions or a typing/style change which
keeps the observable behaviour intact.

## [1.0] - 2026-12-08

### Added

- PHPStan with level `max` is part of `composer test`, configured in `phpstan.neon`
  (`src` and `tests` are analysed, the magic methods and properties of the public API
  are exempted).
- php-cs-fixer with a project specific code style (`.php-cs-fixer.php`) plus the
  scripts `composer cs` (check) and `composer fix` (apply).
- `TemplatestSetter::render()` processes a value the same way `assign()` does, but
  returns it instead of writing it into the chunks of a pattern.
- `TemplatestFilters::get_user_filters()` returns the filters which have been
  registered by the user. It is the explicit counterpart of `get_filters()`.
- `Helper::to_text()`, `Helper::to_int()` and `Helper::to_float()` convert a value
  into a scalar without emitting notices.
- `tests/bootstrap-upstream.php` runs the test suite against the original engine, to
  prove that the suite encodes the original behaviour and not the behaviour of the
  rewrite. The original engine is extracted from the git history of the repository,
  a checkout of the upstream repository can be used as well.
- `tests/CapturesWarnings.php`, a helper trait to assert on the warnings which the
  code under test triggers.
- `docs/CHANGELOG.md`.

### Changed

- The minimum PHP version is raised from 8.3 to **8.4**.
- PHPUnit is updated from `^11.5` to `^12.0`, the configuration is migrated to the
  PHPUnit 12.5 schema and fails on warnings, notices, deprecations and risky tests.
- All classes, methods and properties are fully typed and every file declares
  `strict_types=1`.
- The code style is human oriented: tabs for indentation, Allman braces,
  `snake_case` for functions and variables and `CamelCase` for classes.
- `Templatest::CODE_VERSION` is bumped from `7` to `9`. The compiled template uses a
  named key store now, cache files of the old format are detected and ignored.
- A cache file is only used when its version number matches `Templatest::CODE_VERSION`
  *and* its content has the layout of the current engine. A cache file of another
  version or with a foreign layout is discarded silently and rewritten.
- `Templatest::read()` is typed and returns a `TemplatestUser`.
- The built-in filters are stored separately from the user filters. They are available
  in every instance and, as before, `get_filters()` returns the user filters only.
- `TemplatestFilters::call_filter()` has a default value for its argument list.
- `TemplatestUser::set()` accepts positional path arguments, nested maps and a
  `true` value which instantiates a subpattern without assigning anything to it.
- `TemplatestUser::__get()` reports how often a path has been instantiated.
- `TemplatestUser::__invoke()` forwards its arguments to `set()`.
- `TemplatestSetter::assign()` and `TemplatestSetter::patch()` are typed, a dotted
  filter name is resolved with the `index` filter and the full path.
- `Templatest\Exception\RuntimeException` is thrown instead of the global
  `\RuntimeException`. It extends `\RuntimeException`, so existing catch blocks keep
  working.
- The `README.md` was rewritten. It documents the syntax, the API and the filters of
  the engine as they are implemented, and it lists the deviations from the original
  implementation explicitly.

### Fixed

- `filter_sp2nbsp()` does not emit an "Undefined array key" warning and a deprecation
  any more when the value starts with a space.
- `filter_date()`, `filter_join()` and `filter_number()` do not fail with a
  `TypeError` when the value is a string.
- `TemplatestUser::__invoke()` does not raise an `ArgumentCountError` any more.
- Reading a template does not emit "Undefined array key" and "Undefined property"
  warnings any more.
- Reading a template with a cache file of an older version of the engine does not emit
  an "Undefined array key \"version\"" warning any more. Such a cache file is discarded
  silently, the template is compiled again and the cache file is rewritten.
- `TemplatestFilters` does not create dynamic properties any more when it is used on
  its own, which was deprecated since PHP 8.2.

## [0.9] - 2026-08-25

- Templatest was extracted from WackoWiki into a standalone Composer package.
- The package name in the installation instructions was corrected.
- `TemplatestUser::set()`, `enter()` and `commit()` were corrected.

[Unreleased]: https://github.com/wackowiki/templatest/compare/0.9...HEAD
[0.9]: https://github.com/wackowiki/templatest/releases/tag/0.9
