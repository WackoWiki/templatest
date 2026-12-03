# Templatest

> Push-style (with pull methods for e.g. csrf & i18n) lazy topo-ordered incremental building,
> liberated from von-neumann-style applicative transition template engine for WackoWiki.

Templatest is a lightweight, compiled template engine that separates presentation from
logic. Templates are compiled once into an internal AST of *patterns*, *variables*,
*subpatterns* and *filters*, then rendered by walking the AST and applying transformations
on demand.

## Features

- **Compiled templates** — parsed once, cached to disk, reused across requests
- **Pattern blocks** — define and recall named sections (`[= name =] ... [=]`)
- **Nested subpatterns** — `[= child _ =] ... =]` inside a parent pattern
- **Variables** — `[' var ']` with optional filter pipes (`| upper | default "anon"`)
- **Pull actions** — `[ '' name: arg1 '' ]` to call user-supplied functions at render time
- **Filter pipeline** — built-in filters for escaping, string manipulation, dates, numbers, etc.
- **Auto-indent** — block tags automatically align with their surrounding context
- **Pre-block support** — special handling for `<pre>` and `<textarea>` content
- **Escaper** — context-aware escaping (HTML, HTML attribute, JS, CSS, URL)
- **Pull-style extensibility** — register runtime callbacks (CSRF tokens, i18n, etc.)
- **PHP 8.1+ strict typing** — fully typed, namespaced, framework-independent
- **No runtime Composer dependencies** — PHPUnit only for dev

## Requirements

- PHP **8.1** or later
- `iconv` or `mbstring` extension (for non-UTF-8 encoding support in `TemplatestEscaper`)

## Installation

```bash
composer require wackowiki/templatest
```

## Quick start

### Template file `hello.tpl`

Patterns nest. A name used as `[= item _ =]` inside another pattern is a **subpattern**.
Every variable you assign from PHP must appear as `[' name ']` somewhere in that pattern,
or `set()` reports `variable undeclared`.

```
[ === main === ]
<!DOCTYPE html>
<html>
<head><title>[ ' title ' ]</title></head>
<body>
<h1>Hello, [ ' name ' ]!</h1>
<ul>
	[= item _ =
		<li>[ ' text | e ' ]</li>
	=]
</ul>
</body>
</html>
```

(Use `[==== name ====]` for visual emphasis — any number of `=` signs is fine.)

### Rendering

```php
use Templatest\Templatest;

$tpl = Templatest::read('hello.tpl', '/path/to/cache');

$tpl->title = 'My Page';
$tpl->name  = 'World';

// List items: assign the same path repeatedly.
// The second assignment of a variable that was already set on this pattern
// auto-commits the previous item and starts a new one (see TemplatestUser::set).
$tpl->item_text = 'first';
$tpl->item_text = 'second';

echo $tpl;   // __toString() → commit(root)
```

### Output

```html
<!DOCTYPE html>
<html>
<head><title>My Page</title></head>
<body>
<h1>Hello, World!</h1>
<ul>
	<li>first</li>
	<li>second</li>
</ul>
</body>
</html>
```

## How assignment works (read this)

All of the following is implemented in `TemplatestUser::set()` / `__set()`.

### 1. Underscore paths walk the pattern tree

```php
$tpl->nav_a_href = $url;
// equivalent to:
$tpl->set('nav', 'a', 'href', $url);
```

Segments are split on `_`. Intermediate names must be **subpatterns**
(`[= nav =]`, `[= a =]`). The final name must be a **variable** declared in that
pattern (`[ ' href ' ]`).

If the path does not match the template, you get:

```text
template set: `nav_a_href' variable undeclared
```

### 2. Auto-commit builds lists

When you set a variable that was **already set** on the current pattern instance,
Templatest commits that instance into the parent and re-instantiates the pattern
for the next list item:

```php
$tpl->item_text = 'first';   // instantiate item, set text
$tpl->item_text = 'second';  // text already set → commit first item, new item
```

For multi-field items, set each field **once** per item, then repeat a field to start
the next item:

```php
$tpl->item_href = '/a';
$tpl->item_text = 'A';
$tpl->item_href = '/b';   // commits previous item, starts next
$tpl->item_text = 'B';
```

### 3. `null` and `false` are skipped

```php
$tpl->name = null;   // no-op
$tpl->name = false;  // no-op
$tpl->name = '';     // OK — empty string is assigned
```

### 4. `enter()` / `leave()` only change the name prefix

```php
$tpl->enter('nav_');
$tpl->heading = 'Nearby';     // → nav_heading
$tpl->a_href  = '/Doc';       // → nav_a_href
$tpl->leave();
```

This is identical to writing the full path. It does **not** open a special
transaction and does **not** require a `commit` variable unless your template
declares one (see below).

### 5. Optional `commit | void` alternation (WackoWiki menus / toc)

Some WackoWiki templates declare a dummy variable so PHP can force a new
list instance without repeating a real field:

```
[= li _ =
	<li>[ ' commit | void ' ][ ' toc ' ]
=]
```

```php
$tpl->enter('li_');
$tpl->commit = true;   // marks this li instance; void discards the value
// …
$tpl->leave();
```

You only need this when using `enter()`/`leave()` around complex nested lists
(see `action/toc.php`). Simple lists do not need it — repeating a real variable
is enough (see `action/categories.php`).

### 6. Nested example (categories-style)

Template:

```
[ === main === ]
	[= o _ =
		<ol>
			[= l _ =
				<li><a href="[ ' href ' ]">[ ' category | e ' ]</a></li>
			=]
		</ol>
	=]
```

PHP (`action/categories.php`):

```php
foreach ($categories as $category_id => $category)
{
	$tpl->o_l_category	= $category;
	$tpl->o_l_href		= $this->href('', $page, ['category_id' => $category_id]);
}
```

Or with `enter()`:

```php
$tpl->enter('o_');
foreach ($categories as $category_id => $category)
{
	$tpl->l_category	= $category;
	$tpl->l_href		= $this->href('', $page, ['category_id' => $category_id]);
}
$tpl->leave();
```

## Template syntax

### Quote convention

Tags use `'` delimiters (one or more on each side — cosmetic only):

```
[' var ']
['' var '']
```

### Pattern definition

```
[= pattern_name =]
... body ...
[=]
```

The **first** pattern in a file is the main pattern rendered by default.

Inside a parent, subpatterns are written as:

```
[= child _ =
	... uses [ ' var ' ] ...
=]
```

### Variables and filters

```
[' var_name ']
[' var_name | filter1 | filter2 ']
```

### Pull actions

```
[ '' function_name '' ]
[ '' function_name: arg1 arg2 '' ]
```

### Setup directives

```
.escape html
.escape html pattern_name
.patch patname varname value
.include other_template.tpl
```

## Built-in filters

| Filter | Alias | Description |
|--------|-------|-------------|
| `escape` | `e` | Escape (modes: `html`, `js`, `css`, `url`, `html_attr`, `raw`) |
| `default` |  | Fallback when value is null/false |
| `format` |  | `sprintf` |
| `stringify` |  | Readable string for any value |
| `date` |  | Format Unix timestamp |
| `join` |  | Implode array |
| `lower` / `upper` |  | Case change |
| `number` |  | `number_format` |
| `void` |  | Discard value (returns null) — used for `commit \| void` |
| `index` |  | Nested array path |
| `replace` |  | `str_replace` pairs |
| `json_encode` / `json_decode` |  | JSON |
| `sp2nbsp` |  | Spaces → nbsp |
| `spaceless` |  | Strip whitespace between tags |
| `regex` |  | `preg_replace` |
| `trim` |  | Trim |
| `url_encode` |  | URL-encode |
| `striptags` |  | Strip tags |
| `nl2br` |  | Paragraph breaks |
| `truncate` |  | Truncate with ellipsis |
| `split` |  | Explode / str_split |
| `list` |  | Pick argument by index |
| `enclose` |  | Prefix + postfix |
| `check` / `checkbox` / `select` |  | Form attribute helpers |
| `pre` |  | Mark preformatted (no auto-indent) |

## API reference

### `Templatest::read(string $filename, ?string $cache_dir = null): TemplatestUser`

Compiles (or loads from cache) the template and returns a renderable instance.

### `TemplatestUser`

#### `__set` / `set()`

```php
$tpl->name = 'Alice';
$tpl->user_name = 'Alice';           // path user → name
$tpl->set('user', 'name', 'Alice'); // same
$tpl->set(['name' => 'Alice']);     // array form
```

Undeclared paths trigger a warning: `template set: \`…' variable undeclared`.

#### `__get`

```php
$count = (int) $tpl->name;   // how many times this path was instantiated
```

Returns an **int**, not an object. Chained `$tpl->items->item` does not work.

#### `enter()` / `leave()`

```php
$tpl->enter('user_');
$tpl->name = 'Alice';   // user_name
$tpl->leave();
```

#### Pull functions

```php
$tpl->pull('csrf', function (bool $is_block, string $loc) {
	return '<input type="hidden" name="_token" value="…">';
});
```

#### Rendering

```php
echo $tpl;   // __toString() → commit(root) → final HTML
```

## Caching

Compiled templates are cached when `$cache_dir` is set. Invalidate by changing
source `mtime`, removing the cache file, or clearing the cache directory.

In WackoWiki:

```bash
rm -f _cache/template/*
```

## Architecture

```
src/
├── Templatest.php         # compiler entry; read & cache
├── TemplatestUser.php     # public API; set/enter/commit/__toString
├── TemplatestSetter.php   # assign into chunks; filter pipes
├── TemplatestFilters.php  # built-in filters
├── TemplatestEscaper.php  # context-aware escaping
├── Helper.php             # path, serialize, stringify, …
└── Exception/
```

### Render pipeline

```
$tpl->title = 'Hello';
echo $tpl;
  → __toString()
  → commit(root)
       ├── run pull actions
       ├── recurse committed subpatterns
       └── implode chunks
```

## License

BSD-3-Clause — see `LICENSE` file.
