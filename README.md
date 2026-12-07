## Veil

A fast, lightweight, framework-agnostic PHP template engine.

Although there are some respectable, well-known PHP template engines available, most of them can be extremely complex and include a great deal of customized syntax to learn.
In addition, using proprietary libraries to perform simple functions and iterations can introduce unnecessary complexity and overhead, especially since PHP is a templating language in and of itself.

While it may not be suitable for every outlying case, Veil has been created to provide minimal and rapid template language functionality, including template inheritance, in a simple framework-agnostic library.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

- PHP `^8.4` (Tested up to `8.6`)

## Installation

```shell
composer require bayfrontmedia/veil
```

## Tests

```shell
composer install
composer test
composer analyse
```

## Usage

### Start using Veil

Default configuration:

```php
use Bayfront\Veil\FileNotFoundException;
use Bayfront\Veil\Veil;

$options = [
    'base_path' => '', // Path to template files. Any trailing slash is removed. Default: "" (filesystem root)
    'file_extension' => '.veil.php' // Template file extension, starting with "."
];

$veil = new Veil($options);
```

All options are optional. An `InvalidArgumentException` is thrown if an option is not a string,
or if `file_extension` does not start with `.`.

### Working with content

#### Template tags

A variety of template tags can be used with Veil. 
This allows for functionality such as template inheritance (chaining files), injection of content, and usage of passed parameters.

The following template tags can be used in HTML and view files:

| Tag                                                 | Function                                                                                                               |
|-----------------------------------------------------|------------------------------------------------------------------------------------------------------------------------|
| `@use:path/from/base`                               | Adds contents of another file                                                                                          |
| `@markdown:path/from/base`                          | Adds markdown of another file as HTML (see [markdown](#markdown))                                                      |
| `@inject:type`                                      | Injects content (see [inject](#inject))                                                                                |
| `@section:name`                                     | Defines a section to be placed in a view (see [sections](#sections))                                                   |
| `@place:name`                                       | Places a defined section into the view (see [sections](#sections))                                                     |
| `?@place:name`                                      | Places an optionally defined section into the view (see [sections](#sections))                                         |
| `{{-- Comment --}}`                                 | Everything inside comment tags will be ignored and removed                                                             |
| `{{parameter.name}}`                                | Replaced with escaped value from the `$data` array in dot notation                                                     |
| `{{!parameter.name}}`                               | Replaced with unescaped (raw) value from the `$data` array in dot notation                                             |
| `@hasData:`                                         | Everything inside only visible if data contains key in dot notation                                                    |
| `@hasAnyData:`                                      | Everything inside only visible if data contains at least one key in dot notation                                       |
| `@hasAllData:`                                      | Everything inside only visible if data contains all keys in dot notation                                               |
| `@dataEquals:`                                      | Everything inside only visible if string value of data key in dot notation equals case-sensitive value                 |
| `@dataNotEquals:`                                   | Everything inside only visible if string value of data key in dot notation does not equal case-sensitive value         |
| <code>{{parameter.name&#124;&#124;default}}</code>  | Replaced with escaped value from the `$data` array in dot notation or default value if not existing [(* see note)](#note)         |
| <code>{{!parameter.name&#124;&#124;default}}</code> | Replaced with unescaped (raw) value from the `$data` array in dot notation or default value if not existing [(* see note)](#note) |

#### Note:

The default value in the related examples above can be either a plaintext string, 
or another key on the `$data` array in dot notation.

**Examples:**

```html
@hasData:nested.key
<p>Content only visible if data contains "nested.key".</p>
@endHasData

@hasAnyData:key|nested.key
<p>Content only visible if data contains "key" or "nested.key".</p>
@endHasAnyData

@hasAllData:key|nested.key
<p>Content only visible if data contains "key" and "nested.key".</p>
@endHasAllData

@dataEquals:nested.key|value
<p>Content only visible if data key "nested.key" exists and has case-sensitive value "value".</p>
@endDataEquals

@dataNotEquals:nested.key|value
<p>Content only visible if data key "nested.key" does not exist or does not have case-sensitive value "value".</p>
@endDataNotEquals
```

#### Behavior notes

- Template tags are compiled in this order:
  1. Comments are removed, and `@use` and `@markdown` files are included (recursively).
  2. Sections are defined and placed.
  3. Injectables are injected.
  4. Conditional data blocks (`@hasData`, etc.) are evaluated.
  5. Data values (`{{parameter.name}}`) are inserted.
- Data values are inserted last, and the result is never compiled again, so a value from the `$data` array
cannot contain template tags. For example, a value of `@use:path` is output as text.
- File paths in `@use` and `@markdown` tags may contain letters, numbers, `_`, `-`, `.` and `/`.
Paths containing `..` are not allowed. Section and injectable names may contain letters, numbers, `_`, `-` and `.`.
A tag ends at the first other character, so `<p>@use:path</p>` works as expected.
- Files and sections may be nested up to `Veil::MAX_DEPTH` (`50`) levels deep. Beyond this, a
`Bayfront\Veil\TemplateRecursionException` is thrown. This happens when a file includes itself,
or a section places itself.
- Each file is loaded once per render. If the same file is included more than once, its output is reused.
- A data key exists if it has a value other than `null`. This applies to all conditional data blocks
and to default values. Keys whose value is an array (including an empty array) exist.
- Data values are output as strings. `true` is output as `1`, `false` as an empty string, and objects only if they
implement `Stringable`. Tags for missing keys, `null` values, arrays and other objects are left as-is,
unless a default value is given.
- The condition of a conditional data block is the rest of the line following the tag.
Blocks of the same type cannot be nested inside each other, but blocks of different types can.
- Both `\n` and `\r\n` line endings are supported.
- The compiled output is trimmed.

##### Sections

Sections are used to define a block of HTML using the `@section` tag, 
which is placed in a view using the `@place` tag.

**Example `pages/index`:**

```html
@section:head

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Open+Sans&display=swap" rel="stylesheet">
<style>
    html {
        font-family: 'Open Sans', sans-serif;
    }
</style>

@endsection

@section:content

<p>Welcome, {{name}}!</p>

<p>This is some content.</p>

@endsection

@use:layouts/default
```

**Example `layouts/default`:**

```html
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{title}}</title>

    @place:head

</head>
<body style="background-color:#f0f0f0;color:#323232;">

<div style="max-width:800px;margin:auto;background-color:white;padding:1rem;">

    <h1>{{title}}</h1>

    @place:content

    @use:layouts/partials/sidebar

    @use:layouts/partials/footer

</div>

?@place:end_body

</body>
</html>
```

In the examples above, the sections `head` and `content` are defined in `pages/index`, 
then placed in `layouts/default`.

In addition, an optional `end_body` section is placed before the closing `body` tag.

Sections belong to a single render: a section defined while rendering one view is not available to another.
Sections may place other sections. If a section is defined more than once, the last definition is used.
A `@place` tag for an undefined section is left as-is, and a `?@place` tag for an undefined section is removed.

#### Raw PHP

View files can directly access the `$data` array in raw PHP.
In fact, any other PHP code can be directly embedded in any view file.
However, this should be kept to simple tasks such as performing loop iterations.
Frequently embedding raw PHP from your view may be a sign you have too much logic within the template.

**NOTE:** Output from raw PHP is compiled along with the rest of the file, so it can contain template tags.
Never output untrusted values (such as user input) directly with PHP.
Use `{{parameter.name}}` tags instead, which are escaped and never compiled.

### Public methods

- [getBasePath](#getbasepath)
- [setBasePath](#setbasepath)
- [setMarkdownConverter](#setmarkdownconverter)
- [setHtmlMin](#sethtmlmin)
- [inject](#inject)
- [getHtml](#gethtml)
- [html](#html)
- [getView](#getview)
- [view](#view)
- [markdown](#markdown)
- [minify](#minify)

## getBasePath

**Description:**

Returns base path.

**Parameters:**

- (None)

**Returns:**

- (string)

## setBasePath

**Description:**

Sets base path. Any trailing slash is removed.

**Parameters:**

- `$base_path` (string)

**Returns:**

- (void)

## setMarkdownConverter

**Description:**

Sets the Markdown converter used by [markdown](#markdown) and `@markdown` tags.

Veil uses [CommonMark](https://github.com/thephpleague/commonmark) to convert Markdown.
If no converter is set, a `CommonMarkConverter` is created with options:

- `html_input` = `strip`
- `allow_unsafe_links` = `false`
- `max_nesting_level` = `100`
- `max_delimiters_per_line` = `500`

**Parameters:**

- `$converter` (`League\CommonMark\MarkdownConverter`)

**Returns:**

- (self)

**Example:**

To allow raw HTML in Markdown (only for trusted Markdown):

```php
use League\CommonMark\CommonMarkConverter;

$veil->setMarkdownConverter(new CommonMarkConverter([
    'html_input' => 'allow'
]));
```

## setHtmlMin

**Description:**

Sets the HtmlMin instance used by [minify](#minify), and when compiled HTML is minified.

Veil uses [HtmlMin](https://github.com/voku/HtmlMin) to minify HTML.
If no instance is set, an `HtmlMin` instance is created with `doRemoveOmittedHtmlTags` set to `false`.

**Parameters:**

- `$htmlMin` (`voku\helper\HtmlMin`)

**Returns:**

- (self)

**Example:**

```php
use voku\helper\HtmlMin;

$htmlMin = new HtmlMin();
$htmlMin->doRemoveOmittedHtmlTags(false);
$htmlMin->doRemoveOmittedQuotes(false);

$veil->setHtmlMin($htmlMin);
```

## inject

**Description:**

Add injectable(s) by their respective types.

Default injectable types to use in your templates include:

- `css`: Wraps content into a CSS `<link>` element
- `js`: Wraps content into a `<script>` element
- `head`: Insert content into the `<head>` section
- `end_body`: Insert content just before the `</body>` tag

In addition to the default injectable types, custom types can be added and used.
The URLs given for `css` and `js` are escaped. Content of other types is injected as-is.
An `@inject` tag for a type with no content is removed.

**NOTE:** If `$content` is an array, all injectables will share the same priority.

**Parameters:**

- `$type` (string): Letters, numbers, `_` and `-`, with `.` between them
- `$content` (string|array): String, or list of strings
- `$priority = 5` (int): Injectables of the same type are injected in descending order of priority (higher numbers first).
Injectables with equal priority are injected in the order they were added.

**Returns:**

- (self)

**Throws:**

- `InvalidArgumentException`: If `$type` is not a valid name

**Example:**

```php
$veil->inject('js', 'javascript-file.js');
```

Using the above example, whenever the `@inject:js` template tag appears, it will be replaced with:

```html
<script src="javascript-file.js"></script>
```

## getHtml

**Description:**

Get compiled HTML as a string.

**Parameters:**

- `$html` (string)
- `$data = []` (array): Data to pass to HTML
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (string)

**Throws:**

- `Bayfront\Veil\FileNotFoundException`
- `Bayfront\Veil\TemplateRecursionException`

**Example:**

```php
$html = 'Hello, {{name}}! Please visit: <a href="https://www.example.com">example.com</a>.';

try {

    $html = $veil->getHtml($html, ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

## html

**Description:**

Echo compiled HTML.

**Parameters:**

- `$html` (string)
- `$data = []` (array): Data to pass to HTML
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (void)

**Throws:**

- `Bayfront\Veil\FileNotFoundException`
- `Bayfront\Veil\TemplateRecursionException`

**Example:**

```php
$html = 'Hello, {{name}}! Please visit: <a href="https://www.example.com">example.com</a>.';

try {

    $veil->html($html, ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

## getView

**Description:**

Get compiled template file as a string.

**Parameters:**

- `$file` (string): Path to file from base path, excluding file extension
- `$data = []` (array): Data to pass to view
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (string)

**Throws:**

- `Bayfront\Veil\FileNotFoundException`: If the file does not exist, or its path contains `..`
- `Bayfront\Veil\TemplateRecursionException`

**Example:**

```php
try {

    $html = $veil->getView('/path/to/file', ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

## view

**Description:**

Echo compiled template file.

**Parameters:**

- `$file` (string): Path to file from base path, excluding file extension
- `$data = []` (array): Data to pass to view
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (void)

**Throws:**

- `Bayfront\Veil\FileNotFoundException`: If the file does not exist, or its path contains `..`
- `Bayfront\Veil\TemplateRecursionException`

**Example:**

```php
try {

    $veil->view('/path/to/file', ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

## markdown

**Description:**

Convert Markdown syntax to HTML, using the Markdown converter (see [setMarkdownConverter](#setmarkdownconverter)).

Exceptions from the converter are caught and ignored, and the original Markdown is returned escaped.

**Parameters:**

- `$markdown` (string)
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (string)

**Example:**

Convert a view file containing Markdown to minified HTML:

```php
try {

    $md = $veil->getView('path/to/markdown');

} catch (FileNotFoundException $e) {

    http_response_code(404);
    die('View not found!');

}

echo $veil->markdown($md, true);
```

## minify

**Description:**

Minify HTML, using the HtmlMin instance (see [setHtmlMin](#sethtmlmin)).

**Parameters:**

- `$html` (string)

**Returns:**

- (string)

**Example:**

See [markdown](#markdown).
