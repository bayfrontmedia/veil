## Veil

A fast, lightweight, framework-agnostic PHP template engine.

Although there are some respectable, well-known PHP template engines available, 
most of them can be extremely complex and include a great deal of customized syntax to learn.
In addition, using proprietary libraries to perform simple functions and iterations can introduce 
unnecessary complexity and overhead, especially since PHP is a templating language in and of itself.

While it may not be suitable for every outlying case, Veil has been created to provide minimal 
and rapid template language functionality, including template inheritance, in a simple framework-agnostic library.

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

- PHP `^8.0` (Tested up to `8.5`)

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
    'base_path' => '', // Path to template files (any trailing slash is removed)
    'file_extension' => '.veil.php' // Template file extensions (starting with ".")
];

$veil = new Veil($options);
```

The `$options` parameter is optional.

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
| `{{-- Comment —-}}`                                 | Everything inside comment tags will be ignored and removed                                                             |
| `{{parameter.name}}`                                | Replaced with escaped value from the `$data` array in dot notation                                                     |
| `{{!parameter.name}}`                               | Replaced with unescaped (raw) value from the `$data` array in dot notation                                             |
| `@hasData:`                                         | Everything inside only visible if data contains key in dot notation                                                    |
| `@hasAnyData:`                                      | Everything inside only visible if data contains at least one key in dot notation                                       |
| `@hasAllData:`                                      | Everything inside only visible if data contains all keys in dot notation                                               |
| `@dataEquals:`                                      | Everything inside only visible if string value of data key in dot notation equals case-sensitive value                                 |
| `@dataNotEquals:`                                   | Everything inside only visible if string value of data key in dot notation does not equal case-sensitive value                         |
| <code>{{parameter.name&#124;&#124;default}}</code>  | Replaced with escaped value from the `$data` array in dot notation or default value if not existing [* see note](#note)         |
| <code>{{!parameter.name&#124;&#124;default}}</code> | Replaced with unescaped (raw) value from the `$data` array in dot notation or default value if not existing [* see note](#note) |

#### Note:
> The default value can be either a plaintext string, or another key on the `$data` array in dot notation.

File paths, section names and injectable types may contain letters, numbers, `_`, `-` and `.`, 
and file paths may also contain `/` (including leading `../` segments).
A tag ends at the first other character, so tags can be followed directly by HTML or punctuation, such as `<p>@use:nav</p>`.

A data key exists if it has a non-`null` value. This applies to all conditional data blocks and default values.

Data values are inserted after all other template tags are compiled, and are never compiled again,
so template tags inside data values are output as text.

Files may be nested up to `Veil::MAX_DEPTH` (`50`) levels deep, and sections placed in other sections up to the same depth.
Deeper nesting, such as a file which includes itself, throws a `Bayfront\Veil\TemplateRecursionException`.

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

Sections may also place other sections. Sections are only available within the render in which they are defined.

#### Raw PHP

View files can directly access the `$data` array in raw PHP.
In fact, any other PHP code can be directly embedded in any view file.
However, this should be kept to simple tasks such as performing loop iterations.
Frequently embedding raw PHP from your view may be a sign you have too much logic within the template.

### Public methods

- [getBasePath](#getbasepath)
- [setBasePath](#setbasepath)
- [inject](#inject)
- [getHtml](#gethtml)
- [html](#html)
- [getView](#getview)
- [view](#view)
- [minify](#minify)
- [markdown](#markdown)

<hr />

### getBasePath

**Description:**

Returns base path.

**Parameters:**

- (None)

**Returns:**

- (string)

<hr />

### setBasePath

**Description:**

Sets base path. Any trailing slash is removed.

**Parameters:**

- `$base_path` (string)

**Returns:**

- (void)

<hr />

### inject

**Description:**

Add injectable(s) by their respective types.

Default injectable types to use in your templates include:

- `css`: Wraps content into a CSS `<link>` element
- `js`: Wraps content into a `<script>` element
- `head`: Insert content into the `<head>` section
- `end_body`: Insert content just before the `</body>` tag

In addition to the default injectable types, custom types can be added and used.
The URLs given for `css` and `js` are escaped. Content of other types is injected as-is.

**NOTE:** If `$content` is an array, all injectables will share the same priority.

**Parameters:**

- `$type` (string)
- `$content` (string|array)
- `$priority = 5` (int): Injectables of the same type are injected in descending order of priority (higher numbers first). Injectables with equal priority are injected in the order they were added.

**Returns:**

- (self)

**Example:**

```
$veil->inject('js', 'javascript-file.js');
```

Using the above example, whenever the `@inject:js` template tag appears, it will be replaced with:

```
<script src="javascript-file.js"></script>
```

<hr />

### getHtml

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

<hr />

### html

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

```html
$html = 'Hello, {{name}}! Please visit: <a href="https://www.example.com">example.com</a>.';

try {

    $veil->html($html, ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

<hr />

### getView

**Description:**

Get compiled template file as a string.

**Parameters:**

- `$file` (string): Path to file from base path, excluding file extension
- `$data = []` (array): Data to pass to view
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (string)

**Throws:**

- `Bayfront\Veil\FileNotFoundException`
- `Bayfront\Veil\TemplateRecursionException`

**Example:**

```html
try {

    $html = $veil->getView('/path/to/file', ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

<hr />

### view

**Description:**

Echo compiled template file.

**Parameters:**

- `$file` (string): Path to file from base path, excluding file extension
- `$data = []` (array): Data to pass to view
- `$minify = false` (bool): Minify compiled HTML? See [minify](#minify) for more info.

**Returns:**

- (void)

**Throws:**

- `Bayfront\Veil\FileNotFoundException`
- `Bayfront\Veil\TemplateRecursionException`

**Example:**

```html
try {

    $veil->view('/path/to/file', ['name' => 'John']);

} catch (FileNotFoundException $e) {

    http_response_code(404);

    die($e->getMessage());

}
```

<hr />

### minify

**Description:**

Minify HTML.

Currently, Veil uses [Tiny Html Minifier](https://github.com/pfaciana/tiny-html-minifier) for this method.

**NOTE:** In some cases, HTML may not minify correctly, so use with caution.
It is recommended you test this with your HTML and views before using in production.

**Parameters:**

- `$html` (string)

**Returns:**

- (string)

**Example:**

See [markdown](#markdown).

<hr />

### markdown

**Description:**

Convert Markdown syntax to HTML.

Currently, Veil uses [Parsedown](https://github.com/erusev/parsedown) for this method.

**Parameters:**

- `$markdown` (string)

**Returns:**

- (string)

**Example:**

Convert a view file containing markdown to minified HTML:

```html
try {

    $md = $veil->getView('path/to/markdown');

} catch (FileNotFoundException $e) {

    http_response_code(404);
    die('View not found!');

}

echo $veil->minify($veil->markdown($md));
```