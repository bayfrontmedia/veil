<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Veil;

use Bayfront\Sanitize\Sanitize;
use InvalidArgumentException;
use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Exception\CommonMarkException;
use League\CommonMark\MarkdownConverter;
use RuntimeException;
use Stringable;
use voku\helper\HtmlMin;

/**
 * A fast, lightweight, framework-agnostic PHP template engine.
 *
 * Templates are compiled in this order:
 *
 * 1. Comments are removed, and @use and @markdown files are included (recursively).
 * 2. Sections are defined and placed.
 * 3. Injectables are injected.
 * 4. Conditional data blocks (@hasData, etc.) are evaluated.
 * 5. Data values ({{key}}) are inserted.
 *
 * Data values are inserted last, and the result is never compiled again,
 * so data values cannot contain template tags.
 * @noinspection PhpUndefinedClassInspection
 */
class Veil
{

    /**
     * Maximum depth that files may be included in other files, or sections placed in other sections.
     */
    public const int MAX_DEPTH = 50;

    /**
     * Pattern for section and injectable names: letters, numbers, "_" and "-", with "." between them.
     */
    private const string NAME = '[\w\-]+(?:\.[\w\-]+)*';

    /**
     * Pattern for file paths: segments of letters, numbers, "_" and "-",
     * separated by "/" or ".", with an optional leading "/".
     */
    private const string PATH = '\/?[\w\-]+(?:[.\/][\w\-]+)*';

    /**
     * Conditional data block tags, keyed by opening tag, with their closing tag as value.
     */
    private const array BLOCKS = [
        'hasData' => 'endHasData',
        'hasAnyData' => 'endHasAnyData',
        'hasAllData' => 'endHasAllData',
        'dataEquals' => 'endDataEquals',
        'dataNotEquals' => 'endDataNotEquals'
    ];

    private string $base_path = '';

    private string $file_extension = '.veil.php';

    private ?MarkdownConverter $markdownConverter = null;

    private ?HtmlMin $htmlMin = null;

    /**
     * Content added with inject(), keyed by type.
     *
     * @var array<string, list<array{content: string, priority: int}>>
     */
    private array $injectables = [
        'css' => [],
        'js' => [],
        'head' => [],
        'end_body' => []
    ];

    /**
     * Options:
     *
     * - base_path (string): Path to template files. Any trailing slash is removed. Default: "" (filesystem root)
     * - file_extension (string): Template file extension, starting with ".". Default: ".veil.php"
     *
     * @param array<string, mixed> $options
     * @throws InvalidArgumentException If an option is not a string, or file_extension does not start with "."
     */
    public function __construct(array $options = [])
    {

        $base_path = $options['base_path'] ?? '';
        $file_extension = $options['file_extension'] ?? $this->file_extension;

        if (!is_string($base_path) || !is_string($file_extension)) {
            throw new InvalidArgumentException('Options "base_path" and "file_extension" must be strings');
        }

        if (!str_starts_with($file_extension, '.')) {
            throw new InvalidArgumentException('Option "file_extension" must start with "."');
        }

        $this->setBasePath($base_path);
        $this->file_extension = $file_extension;

    }

    /**
     * Returns base path.
     *
     * @return string
     */
    public function getBasePath(): string
    {
        return $this->base_path;
    }

    /**
     * Sets base path. Any trailing slash is removed.
     *
     * @param string $base_path
     * @return void
     */
    public function setBasePath(string $base_path): void
    {
        $this->base_path = rtrim($base_path, '/');
    }

    /**
     * Add injectable(s) by their respective types.
     *
     * Default injectable types:
     * - css: Wraps content into a CSS <link> element
     * - js: Wraps content into a <script> element
     * - head: Insert content into the <head> section
     * - end_body: Insert content just before the </body> tag
     *
     * In addition to the default injectable types, custom types can be added and used.
     * The URLs given for css and js are escaped. Content of other types is injected as-is.
     * An @inject tag for a type with no content is removed.
     *
     * NOTE: If $content is an array, all injectables will share the same priority.
     *
     * @param string $type Letters, numbers, "_" and "-", with "." between them
     * @param string|list<string> $content
     * @param int $priority Injectables of the same type are injected in descending order of priority
     * (higher numbers first). Injectables with equal priority are injected in the order they were added.
     * @return self
     * @throws InvalidArgumentException If $type is not a valid name
     */
    public function inject(string $type, array|string $content, int $priority = 5): self
    {

        if (1 !== preg_match('/^' . self::NAME . '$/', $type)) {
            throw new InvalidArgumentException('Invalid injectable type: ' . $type);
        }

        foreach ((array)$content as $inject) {
            $this->injectables[$type][] = [
                'content' => $inject,
                'priority' => $priority
            ];

        }

        return $this;

    }

    /**
     * Get compiled HTML as a string.
     *
     * @param string $html
     * @param array<mixed> $data Data to pass to HTML
     * @param bool $minify Minify compiled HTML?
     * @return string
     * @throws FileNotFoundException
     * @throws TemplateRecursionException
     */
    public function getHtml(string $html, array $data = [], bool $minify = false): string
    {
        return $this->compile($html, $data, $minify);
    }

    /**
     * Echo compiled HTML.
     *
     * @param string $html
     * @param array<mixed> $data Data to pass to HTML
     * @param bool $minify Minify compiled HTML?
     * @return void
     * @throws FileNotFoundException
     * @throws TemplateRecursionException
     */
    public function html(string $html, array $data = [], bool $minify = false): void
    {
        echo $this->getHtml($html, $data, $minify);
    }

    /**
     * Get compiled template file as a string.
     *
     * @param string $file Path to file from base path, excluding file extension
     * @param array<mixed> $data Data to pass to view
     * @param bool $minify Minify compiled HTML?
     * @return string
     * @throws FileNotFoundException If the file does not exist, or its path contains ".."
     * @throws TemplateRecursionException
     */
    public function getView(string $file, array $data = [], bool $minify = false): string
    {

        $cache = [];

        return $this->compile($this->loadFile($file, $data, $cache), $data, $minify, $cache);

    }

    /**
     * Echo compiled template file.
     *
     * @param string $file Path to file from base path, excluding file extension
     * @param array<mixed> $data Data to pass to view
     * @param bool $minify Minify compiled HTML?
     * @return void
     * @throws FileNotFoundException If the file does not exist, or its path contains ".."
     * @throws TemplateRecursionException
     */
    public function view(string $file, array $data = [], bool $minify = false): void
    {
        echo $this->getView($file, $data, $minify);
    }

    /**
     * Sets the Markdown converter used by markdown() and @markdown tags.
     *
     * See: https://github.com/thephpleague/commonmark
     *
     * If not set, a CommonMarkConverter is created with options:
     * - `html_input` = 'strip'
     * - `allow_unsafe_links` = false
     * - `max_nesting_level` = 100
     * - `max_delimiters_per_line` = 500
     *
     * @param MarkdownConverter $converter
     * @return self
     */
    public function setMarkdownConverter(MarkdownConverter $converter): self
    {
        $this->markdownConverter = $converter;
        return $this;
    }

    /**
     * Sets the HtmlMin instance used by minify(), and when compiled HTML is minified.
     *
     * See: https://github.com/voku/HtmlMin
     *
     * If not set, an HtmlMin instance is created with `doRemoveOmittedHtmlTags` set to `false`.
     *
     * @param HtmlMin $htmlMin
     * @return self
     */
    public function setHtmlMin(HtmlMin $htmlMin): self
    {
        $this->htmlMin = $htmlMin;
        return $this;
    }

    /**
     * Convert Markdown syntax to HTML, using the Markdown converter (see setMarkdownConverter()).
     *
     * Exceptions from the converter are caught and ignored, and the original Markdown is returned escaped.
     *
     * @param string $markdown
     * @param bool $minify Minify compiled HTML?
     * @return string
     */
    public function markdown(string $markdown, bool $minify = false): string
    {

        try {

            $this->markdownConverter ??= new CommonMarkConverter([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 100,
                'max_delimiters_per_line' => 500
            ]);

            $html = $this->markdownConverter->convert($markdown)->getContent();

        } catch (CommonMarkException) { // Fail silently
            $html = $this->escape($markdown);
        }

        return $minify ? $this->minify($html) : $html;

    }

    /**
     * Minify HTML, using the HtmlMin instance (see setHtmlMin()).
     *
     * @param string $html
     * @return string
     */
    public function minify(string $html): string
    {

        if (null === $this->htmlMin) {
            $this->htmlMin = new HtmlMin();
            $this->htmlMin->doRemoveOmittedHtmlTags(false);
        }

        return $this->htmlMin->minify($html);

    }

    /*
     * |--------------------------------------------------------------------------
     * | Compiling
     * |--------------------------------------------------------------------------
     */

    /**
     * Compile template tags into HTML.
     *
     * @param string $html
     * @param array<mixed> $data
     * @param bool $minify
     * @param array<string, string> $cache Output of files already loaded during this render, keyed by path
     * @return string
     * @throws FileNotFoundException
     * @throws TemplateRecursionException
     */
    private function compile(string $html, array $data, bool $minify, array $cache = []): string
    {

        $html = $this->expandIncludes($html, $data, $cache, 0);

        // Sections

        $sections = [];

        $html = $this->replace('/@section:(' . self::NAME . ')(.*?)@endsection/s', function (array $match) use (&$sections): string {
            $sections[$match[1]] = trim($match[2]);
            return '';
        }, $html);

        $html = $this->placeSections($html, $sections, 0);

        // Injectables

        $html = $this->replace('/@inject:(' . self::NAME . ')/', fn(array $match): string => $this->getInjectable($match[1]), $html);

        // Conditional data blocks

        foreach (self::BLOCKS as $open => $close) {

            $html = $this->replace('/@' . $open . ':([^\r\n]*)\R(.*?)@' . $close . '/s', function (array $match) use ($open, $data): string {
                return $this->isTrue($open, trim($match[1]), $data) ? $match[2] : '';
            }, $html);

        }

        // Data values: {{key}}, {{!key}}, {{key||default}} and {{!key||default}}

        $html = $this->replace('/{{(!?)([^{}|\r\n]+?)(?:\|\|([^{}\r\n]*?))?}}/', function (array $match) use ($data): string {

            $value = $this->toString($this->getData($data, $match[2]));

            if (null === $value && isset($match[3])) { // Default value: a data key, or a string
                $value = $this->toString($this->getData($data, $match[3])) ?? $match[3];
            }

            if (null === $value) { // Not in data: leave tag as-is
                return $match[0];
            }

            return '!' === $match[1] ? $value : $this->escape($value);

        }, $html);

        $html = trim($html);

        return $minify ? $this->minify($html) : $html;

    }

    /**
     * Remove comments and replace @use and @markdown tags with the contents of their files.
     *
     * @param string $html
     * @param array<mixed> $data
     * @param array<string, string> $cache
     * @param int $depth
     * @return string
     * @throws FileNotFoundException
     * @throws TemplateRecursionException
     * @noinspection PhpUndefinedClassInspection
     */
    private function expandIncludes(string $html, array $data, array &$cache, int $depth): string
    {

        if ($depth > self::MAX_DEPTH) {
            throw new TemplateRecursionException('Files are nested deeper than the maximum depth of ' . self::MAX_DEPTH);
        }

        $html = $this->replace('/{{--.*?--}}/s', fn(): string => '', $html);

        // Split into: [text, type, path, text, type, path, ..., text]

        $parts = preg_split('/@(use|markdown):(' . self::PATH . ')/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if (false === $parts) {
            throw new RuntimeException('Unable to compile template: ' . preg_last_error_msg());
        }

        $return = '';

        for ($i = 0, $count = count($parts); $i < $count; $i += 3) {

            $return .= $parts[$i];

            if (!isset($parts[$i + 2])) {
                break;
            }

            $content = $this->loadFile($parts[$i + 2], $data, $cache);

            if ('markdown' === $parts[$i + 1]) {
                $content = $this->markdown($content);
            }

            $return .= $this->expandIncludes($content, $data, $cache, $depth + 1);

        }

        return $return;

    }

    /**
     * Replace @place and ?@place tags with their section content.
     * Undefined required sections are left as-is, and undefined optional sections are removed.
     *
     * @param string $html
     * @param array<string, string> $sections
     * @param int $depth
     * @return string
     * @throws TemplateRecursionException
     */
    private function placeSections(string $html, array $sections, int $depth): string
    {

        if ($depth > self::MAX_DEPTH) {
            throw new TemplateRecursionException('Sections are nested deeper than the maximum depth of ' . self::MAX_DEPTH);
        }

        return $this->replace('/(\?)?@place:(' . self::NAME . ')/', function (array $match) use ($sections, $depth): string {

            if (isset($sections[$match[2]])) {
                return $this->placeSections($sections[$match[2]], $sections, $depth + 1);
            }

            return '?' === $match[1] ? '' : $match[0];

        }, $html);

    }

    /**
     * Is the condition of a conditional data block true?
     *
     * @param string $block Opening tag
     * @param string $condition
     * @param array<mixed> $data
     * @return bool
     */
    private function isTrue(string $block, string $condition, array $data): bool
    {

        $keys = explode('|', $condition);

        return match ($block) {
            'hasData' => $this->hasData($data, $condition),
            'hasAnyData' => array_any($keys, fn(string $key): bool => $this->hasData($data, $key)),
            'hasAllData' => array_all($keys, fn(string $key): bool => $this->hasData($data, $key)),
            'dataEquals' => $this->dataEquals($data, $condition),
            'dataNotEquals' => !$this->dataEquals($data, $condition),
            default => false
        };

    }

    /**
     * Does data contain a key in dot notation with a non-null value?
     *
     * @param array<mixed> $data
     * @param string $key
     * @return bool
     */
    private function hasData(array $data, string $key): bool
    {
        return null !== $this->getData($data, $key);
    }

    /**
     * Does the string value of a data key equal a case-sensitive value?
     *
     * @param array<mixed> $data
     * @param string $condition "key|value"
     * @return bool
     */
    private function dataEquals(array $data, string $condition): bool
    {

        $parts = explode('|', $condition, 2);

        return isset($parts[1]) && $this->toString($this->getData($data, $parts[0])) === $parts[1];

    }

    /**
     * Get a data value using dot notation, or null if not existing.
     *
     * @param array<mixed> $data
     * @param string $key
     * @return mixed
     */
    private function getData(array $data, string $key): mixed
    {

        if (array_key_exists($key, $data)) {
            return $data[$key];
        }

        foreach (explode('.', $key) as $segment) {

            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return null;
            }

            $data = $data[$segment];

        }

        return $data;

    }

    /**
     * Convert a data value to a string, or null if it cannot be output (null, arrays and non-Stringable objects).
     *
     * @param mixed $value
     * @return string|null
     */
    private function toString(mixed $value): ?string
    {

        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? '1' : '',
            is_int($value), is_float($value), $value instanceof Stringable => (string)$value,
            default => null
        };

    }

    /**
     * Escape a string for output in HTML.
     *
     * @param string $value
     * @return string
     */
    private function escape(string $value): string
    {

        $escaped = Sanitize::escape($value);

        return is_string($escaped) ? $escaped : '';

    }

    /**
     * Get the output of a template file, loading each file only once per render.
     *
     * @param string $file Path to file from base path, excluding file extension
     * @param array<mixed> $data
     * @param array<string, string> $cache
     * @return string
     * @throws FileNotFoundException
     */
    private function loadFile(string $file, array $data, array &$cache): string
    {

        $relative = ltrim($file, '/');

        if ('' === $relative
            || str_contains($relative, "\0")
            || in_array('..', preg_split('/[\/\\\\]/', $relative) ?: [], true)) {
            throw new FileNotFoundException('Invalid view path: ' . $file);
        }

        $path = $this->base_path . '/' . $relative . $this->file_extension;

        if (isset($cache[$path])) {
            return $cache[$path];
        }

        if (!is_file($path)) {
            throw new FileNotFoundException('Unable to load view: ' . $relative);
        }

        return $cache[$path] = $this->requireToString($path, $data);

    }

    /**
     * Require a file and return its output. The file can access the $data array.
     *
     * @param string $path
     * @param array<mixed> $data
     * @return string
     */
    private function requireToString(string $path, /* @noinspection PhpUnusedParameterInspection */ array $data): string
    {

        $level = ob_get_level();

        ob_start();

        try {
            require $path;
            return (string)ob_get_clean();
        } finally {
            while (ob_get_level() > $level) { // If the file threw, or left buffers open
                ob_end_clean();
            }
        }

    }

    /**
     * Returns a string of content to be injected, in descending order of priority.
     *
     * @param string $type
     * @return string
     */
    private function getInjectable(string $type): string
    {

        $injectables = $this->injectables[$type] ?? [];

        usort($injectables, fn(array $a, array $b): int => $b['priority'] <=> $a['priority']); // Stable

        $return = '';

        foreach ($injectables as $injectable) {

            $return .= match ($type) {
                'css' => '<link rel="stylesheet" href="' . $this->escape($injectable['content']) . '" type="text/css" media="all" />',
                'js' => '<script src="' . $this->escape($injectable['content']) . '"></script>',
                default => $injectable['content']
            } . "\n";

        }

        return $return;

    }

    /**
     * preg_replace_callback() which throws instead of returning null on failure.
     *
     * @param string $pattern
     * @param callable(array<array-key, string>): string $callback
     * @param string $subject
     * @return string
     * @throws RuntimeException If the regular expression fails (for example, by exceeding the backtrack limit)
     */
    private function replace(string $pattern, callable $callback, string $subject): string
    {

        $result = preg_replace_callback($pattern, $callback, $subject);

        if (null === $result) {
            throw new RuntimeException('Unable to compile template: ' . preg_last_error_msg());
        }

        return $result;

    }

}
