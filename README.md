# Templatest

> Push-style (with pull methods for e.g. csrf & i18n), lazy, topo-ordered incremental
> template engine for [WackoWiki](https://wackowiki.org).

Templatest compiles a template file once into an internal structure of **patterns**,
**variables**, **subpatterns** and **pulls**, and renders it by walking that structure.
The application *pushes* values into the template; a small number of *pull* functions may
be registered to fetch values while the template is rendered.

* Compiled templates — parsed once, optionally cached on disk and reused
* Named patterns — `[ === main === ]` and friends
* Subpatterns — a pattern can call another pattern, recursively
* Filter pipes — `[ ' name | upper | default "anonymous" ' ]`
* Pull actions — `[ ' csrf: save ' ]` calls a function registered by the application
* Auto-indentation — block tags are indented relative to the place they are inserted
* Setup directives — `.escape`, `.patch` and `.include`

## Requirements

* PHP 8.4 or newer
* [Composer](https://getcomposer.org/)

## Installation

```bash
composer require wackowiki/templatest
```

## Quick start

Template file `hello.tpl`:

```
[ === main === ]
<h1>[ ' title ' ]</h1>
<p>Hello, [ ' name | default "world" ' ]!</p>
```

```php
<?php

use Templatest\Templatest;

$tpl = Templatest::read(__DIR__ . '/hello.tpl');

$tpl->title = 'Welcome';
$tpl->name  = 'Alice';

echo $tpl;
```

```html
<h1>Welcome</h1>
<p>Hello, Alice!</p>
```

`Templatest::read()` returns a `Templatest\TemplatestUser` instance. Casting it to a
string renders the template.

## Template syntax

### Patterns

A pattern is introduced by a line which consists of brackets, equal signs and a name:

```
[ === main === ]
```

* The number of equal signs is free, `[ === main === ]` and `[ == main == ]` are equivalent.
* The name must be alphanumeric and start with a letter (`[a-z][a-z\d]*`, case-insensitive).
* The **first** pattern of a file is the *main* pattern, it is the one which is rendered.
* A pattern is **not terminated**. It ends where the next pattern begins or at the end of
  the file. A line which only contains `[ ==== ]` is ordinary text.

```
[ === main === ]
The body of the main pattern.

[ === footer === ]
The body of the footer pattern.
```

### Tags

Inside a pattern a *tag* is a bracketed, quoted string:

```
[ ' content ' ]
```

The number of quotes in front of and behind the content has to be the same, but it does
**not** select the kind of the tag — the content does. A tag with mismatched quotes
(`[ ' content '' ]`) is not a tag at all, it stays literal text.

The content of a tag is one of the following:

| Content | Meaning |
|---|---|
| `name` | a variable, `name` must be alphanumeric and start with a letter |
| `prefix:` | a pull action without arguments |
| `prefix: arg` | a pull action with arguments |
| `name` | a call of the pattern `name`, if a pattern of that name exists |
| `sub name` | a call of the pattern `name` as the subpattern `sub` |

The kinds are tried in exactly this order, so a tag which names an existing pattern
always calls that pattern, even if the name would also be a valid variable name.

A pattern call may be given a name of its own. This is how the same pattern is used
twice in one place:

```
[ === main === ]
[ ' left column ' ][ ' right column ' ]

[ === column === ]
[ ' text ' ]
```

The first word is the name of the subpattern, the second one is the pattern which is
called:

```php
$tpl->left_text  = 'left';
$tpl->right_text = 'right';
```

Variable names in tags must not contain an underscore, `item_text` is *not* a variable.
Underscores separate the path segments of the *PHP* API (see below), not the name of a
variable inside a template.

### Filter pipes

The content of a tag may be followed by a pipe of filters:

```
[ ' name | upper | default "anonymous" ' ]
```

* The pipe is split into segments, the first segment contains the variable, the pull or
  the pattern call, every following segment is a filter with its arguments.
* Arguments may be quoted with `"` (C style escape sequences) or with `'` (backslash
  escape sequences).
* `#` or `//` starts a comment, everything from there on is ignored.

```
[ ' body | nl2br | truncate 80 ' ]
[ ' body | enclose "<p>" "</p>" ' ]
[ ' body | upper # shout it ' ]
```

When a filter name contains a dot, the value is indexed instead of being filtered:

```
[ ' user.name ' ]
```

is a shortcut for

```
[ ' user | .name ' ]
```

which reads the key `name` of the array which was assigned to `user`.

### Pull actions

A pull action calls a function which the application has registered:

```
[ === main === ]
[ ' csrf: save ' ]
```

The first word of the tag must end with a colon. The remaining words of the *same* pipe
segment are passed to the function as arguments. The function receives the
block/inline flag and the location of the tag first:

```php
$tpl->pull('csrf', function (bool $is_block, string $location, string $action): string {
    return '<input type="hidden" name="_action" value="' . $action . '">';
});
```

An unknown pull is a fatal error at render time.

A pattern is instantiated lazily, it only comes to life when the first value is set.
A template which consists of pulls only therefore renders an empty string until a
variable of it is set.

### Inline subpatterns

A subpattern may be defined inside a pattern:

```
[ === main === ]
<ul>
[= row _ =
	<li>[ ' title ' ]</li>
=]
</ul>
```

* The definition starts with `[= name =` or `[= name _ =` — note that the opening line
  has **no** closing bracket — and it is closed by a line which contains `=]`.
* Without the trailing underscore the definition becomes a pattern of its own, which is
  named `name` and is inserted at the place of the definition.
* With the trailing underscore the definition is anonymous, it is inserted as the
  subpattern `name` and is only reachable through that name.
* The body of the definition is indented by one tab, the indentation is removed again
  when the subpattern is rendered.

An opening line **with** a closing bracket, e.g. `[= name =]`, is a plain pattern
header, just like `[ === name === ]`.

```
[ === main === ]
[ ''' row ''' ]

[ === row === ]
<li>[ ' title ' ]</li>
```

### Setup directives

Setup directives are only allowed *outside* of a pattern, at the top of a file:

```
.escape html
.patch main title Untitled
.include _header.tpl
```

| Directive | Meaning |
|---|---|
| `.escape mode` | set the default escaping mode of all patterns |
| `.escape mode pattern` | override the escaping mode of a single pattern, needs a preceding `.escape mode` |
| `.patch pattern variable value` | assign a fixed value to a variable of a pattern |
| `.include file` | insert the patterns of another file, relative to the current file |

The escaping modes are the ones of the `escape` filter, e.g. `html`, `js`, `css`, `url`,
`attr` and `raw`. The default mode is `raw`, i.e. values are **not** escaped unless the
template asks for it.

## PHP API

### `Templatest\Templatest`

```php
Templatest::read(string $filename, ?string $cache_dir = null): TemplatestUser
```

Reads a template file, compiles it (or loads a compiled cache file) and returns a
renderable instance. When `$cache_dir` is given, the compiled template is cached in that
directory. The cache is invalidated automatically when the template or one of its
included files changes.

| Method | Description |
|---|---|
| `read()` | compile a template and return an instance |
| `compute_prefix(string $text): int` | the indentation of a block of text |
| `sanitize(string $line): string` | remove `\r`, `\v` and `\0` from a line |
| `reset_state(): void` | drop all cached templates, intended for tests |

### `Templatest\TemplatestUser`

| Member | Description |
|---|---|
| `set(mixed ...$args): void` | set one or more values |
| `__set($name, $value)` | set a value, `$tpl->name = 'value'` |
| `__get($name): int` | how often a path has been instantiated |
| `__invoke(...$args): void` | shortcut for `set()` |
| `enter(string $base): int` | enter a context, all names are prefixed with `$base` |
| `leave(?int $to = null): void` | leave the current context |
| `pull(string $id, callable $func): void` | register a pull function |
| `filter(string $id, callable $func): void` | register a filter |
| `set_filters(array $list): void` | register a list of filters |
| `get_filters(): array` | the filters which have been registered by the user |
| `__call($name, $args)` | clone the template and render another pattern |
| `__toString(): string` | render the template |

#### Setting values

A path is a list of names which addresses a variable of a subpattern. The path segments
are separated by an underscore, or passed as separate arguments:

```php
$tpl->nav_item_text = 'Hello';       // variable "text" of the subpattern "item" of "nav"
$tpl->set('nav_item_text', 'Hello'); // the same
$tpl->set('nav', 'item', 'text', 'Hello'); // the same
$tpl->set(['nav', 'item', 'text'], 'Hello'); // the same
```

A subpattern may also be filled with a map:

```php
$tpl->set('item', ['text' => 'Hello', 'href' => '/page']);
```

Setting a variable which is already set **commits** the pattern and instantiates a new
one. This is how repeating rows are produced:

```php
$tpl->row_title = 'first';
$tpl->row_title = 'second';
```

renders the row pattern twice. `$tpl->row` reports how often the row pattern has been
instantiated.

`false` and `null` are ignored, a `true` value instantiates a subpattern without
assigning anything to it.

#### Contexts

`enter()` and `leave()` prefix all names, which is handy for loops:

```php
$tpl->enter('user_');
$tpl->name = 'Alice';
$tpl->leave();
```

The template must contain a matching subpattern, e.g. `[= user _ = ... =]`.

#### Cloning

Calling an unknown method clones the template and renders another pattern of it:

```php
$other = $tpl->other(); // renders the pattern "other"
```

The clone shares the pulls and the filters of the original template.

### Built-in filters

| Filter | Arguments | Description |
|---|---|---|
| `escape`, `e` | `mode` | escape the value, modes: `html`, `js`, `css`, `url`, `attr`, `raw` |
| `default` | `fallback` | substitute the fallback for `null` and `false` |
| `format` | `format` | `sprintf()` the value |
| `stringify` | | turn the value into a readable string |
| `date` | `format` | format a unix timestamp |
| `join` | `glue` | join an array |
| `lower` | | lower case |
| `upper` | | upper case |
| `number` | `decimals`, `dec_point`, `thousands_sep` | format a number, defaults: `0`, `,`, `.` |
| `void` | | discard the value |
| `index` | `path` | read a nested value by a dotted path |
| `replace` | `search`, `replace`, … | replace pairs of strings |
| `json_encode` | `options`… | `json_encode()`, options are `JSON_*` constants |
| `json_decode` | | `json_decode()` into an array |
| `sp2nbsp` | | replace spaces with non-breaking spaces |
| `spaceless` | | remove superfluous whitespace between HTML tags |
| `regex` | `pattern`, `replacement`, `limit`, `strict` | `preg_replace()` |
| `trim` | `characters` | `trim()` |
| `url_encode` | | `urlencode()`, arrays become query strings |
| `striptags` | `allowable_tags` | `strip_tags()` |
| `nl2br` | | turn newlines into paragraphs |
| `truncate` | `length`, `ellipsis` | shorten a long value |
| `split` | `delimiter`, `limit` | split a string into an array |
| `list` | `items`… | pick an element of a list |
| `dbg` | | dump the value |
| `enclose` | `prefix`, `postfix` | enclose the value |
| `check` | `value` | render the attributes of a checked checkbox |
| `checkbox` | | render the attributes of a checked checkbox |
| `select` | `value` | render the attributes of a selected option |
| `pre` | | do not indent the value |

A filter which is not known triggers a warning and leaves the value unchanged.

User filters are registered with `filter()` or `set_filters()` and receive the value as
their first argument:

```php
$tpl->filter('number_format', fn($value, $decimals = 0) => number_format($value, $decimals));
```

## Caching

`Templatest::read($filename, $cache_dir)` stores the compiled template in `$cache_dir`.
The cache file is named after the template file and it is refreshed automatically when
the template or one of the files it includes is modified. Clearing the write bits of a
cache file disables it, which is the "turn cache off" feature of WackoWiki.

The format of the cache changed with this release, `Templatest::CODE_VERSION` was
bumped accordingly. A cache file which was written by another version of the engine,
or whose content is damaged, is detected and discarded silently: the template is
compiled again and the cache file is rewritten with the current format.

## Notes on this implementation

This release modernizes the library (PHP 8.4, PHPUnit 12, PHPStan level max, a
human-oriented code style) **without changing the semantics of the template syntax, the
public API or the logic**. The behavior was verified against the original engine by
compiling and rendering all templates of the WackoWiki distribution with both engines
and comparing the results.

The following deviations from the original implementation exist, they are all
non-breaking:

* Template errors are thrown as `Templatest\Exception\RuntimeException` now instead of
  the global `\RuntimeException`. It extends `\RuntimeException`, so it can be caught
  as before.
* `filter_sp2nbsp()` does not emit an "Undefined array key" warning and a deprecation
  any more when the value starts with a space.
* Undefined array keys and undefined properties do not produce warnings any more.
* `call_filter()` accepts an empty list of arguments.
* `TemplatestUser::__invoke()` works, the original implementation always raised an
  `ArgumentCountError`.
* `Helper::to_text()`, `Helper::to_int()` and `Helper::to_float()` convert values into
  scalars without emitting notices.

## Development

```bash
composer install

composer test    # PHPStan (level max) and PHPUnit
composer cs      # check the code style
composer fix     # fix the code style
```

The test suite is written against the behavior of the original engine. It can be run
against the original sources to prove that both engines behave the same:

```bash
vendor/bin/phpunit --bootstrap tests/bootstrap-upstream.php
```

The original engine is the committed state of this repository, the bootstrap extracts it
from the git history. A checkout of the upstream repository can be used as well:

```bash
TEMPLATEST_UPSTREAM_SRC=/path/to/original/src vendor/bin/phpunit --bootstrap tests/bootstrap-upstream.php
```

The tests of the internal store layout (`TemplatestSetterTest`) and the tests of the
documented deviations are skipped in that run, everything else has to pass with both
engines.

The test suite can also be run against any other checkout of the engine, for example
to compare two versions with each other:

```bash
TEMPLATEST_ENGINE_SRC=/path/to/src vendor/bin/phpunit --bootstrap tests/bootstrap-engine.php
```

## Documentation

* [`docs/TEMPLATEST_DOCUMENTATION.md`](docs/TEMPLATEST_DOCUMENTATION.md) — the technical
  documentation of the engine: architecture, syntax, filters, API and examples. This
  README is the quick reference, the document is the detailed reference — the two
  should not be mixed up.
* [`docs/CHANGELOG.md`](docs/CHANGELOG.md) — the notable changes of the releases

The documentation is guarded by a test: `tests/DocumentationTest.php` parses it,
checks that every PHP code block is valid, that every method which is called in it
exists, that every public method of the engine is documented and that the names of
the patterns and of the variables are valid.

## License

BSD-3-Clause, see [LICENSE](LICENSE).
