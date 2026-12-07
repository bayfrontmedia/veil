<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Veil;

use Bayfront\Sanitize\Sanitize;
use Minifier\TinyMinify;
use Parsedown;
use RuntimeException;
use Stringable;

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
    public const MAX_DEPTH = 50;

    /**
     * Pattern for section and injectable names: letters, numbers, "_" and "-", with "." between them.
     */
    private const NAME = '[\w\-]+(?:\.[\w\-]+)*';

    /**
     * Pattern for file paths: segments of letters, numbers, "_" and "-",
     * separated by "/" or ".", with an optional leading "/" or leading "../" segments.
     */
    private const PATH = '(?:\/|(?:\.\.\/)+)?[\w\-]+(?:[.\/][\w\-]+)*';

    /**
     * Conditional data block tags, keyed by opening tag, with their closing tag as value.
     */
    private const BLOCKS = [
        'hasData' => 'endHasData',
        'hasAnyData' => 'endHasAnyData',
        'hasAllData' => 'endHasAllData',
        'dataEquals' => 'endDataEquals',
        'dataNotEquals' => 'endDataNotEquals'
    ];

    /**
     * @var array{base_path: string, file_extension: string}
     */
    private array $options;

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
     * - file_extension (string): Template file extension, including the ".". Default: ".veil.php"
     *
     * @param array<string, string> $options
     */
    public function __construct(array $options = [])
    {

        $options = array_merge([
            'base_path' => '',
            'file_extension' => '.veil.php'
        ], $options);

        $this->options = [
            'base_path' => rtrim($options['base_path'], '/'),
            'file_extension' => $options['file_extension']
        ];

    }

    /**
     * Returns base path.
     *
     * @return string
     */
    public function getBasePath(): string
    {
        return $this->options['base_path'];
    }

    /**
     * Sets base path. Any trailing slash is removed.
     *
     * @param string $base_path
     * @return void
     */
    public function setBasePath(string $base_path): void
    {
        $this->options['base_path'] = rtrim($base_path, '/');
    }

    /**
     * Add injectable(s) by their respective types.
     *
     * In addition to the default injectable types, custom types can be added and used.
     * The URLs given for css and js are escaped. Content of other types is injected as-is.
     *
     * NOTE: If $content is an array, all injectables will share the same priority.
     *
     * @param string $type
     * @param string|list<string> $content
     * @param int $priority Injectables of the same type are injected in descending order of priority
     * (higher numbers first). Injectables with equal priority are injected in the order they were added.
     * @return self
     */
    public function inject(string $type, array|string $content, int $priority = 5): self
    {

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
     * @throws FileNotFoundException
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
     * @throws FileNotFoundException
     * @throws TemplateRecursionException
     */
    public function view(string $file, array $data = [], bool $minify = false): void
    {
        echo $this->getView($file, $data, $minify);
    }

    /**
     * Minify HTML.
     *
     * See: https://github.com/pfaciana/tiny-html-minifier
     *
     * @param string $html
     * @return string
     */
    public function minify(string $html): string
    {
        return TinyMinify::html($html);
    }

    /**
     * Convert Markdown syntax to HTML.
     *
     * See: https://github.com/erusev/parsedown
     *
     * @param string $markdown
     * @return string
     */
    public function markdown(string $markdown): string
    {
        $md = new Parsedown();
        return $md->text($markdown);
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

        $html = $this->replace('/@inject:(' . self::NAME . ')/', function (array $match): string {
            return isset($this->injectables[$match[1]]) ? $this->getInjectable($match[1]) : $match[0];
        }, $html);

        foreach (array_keys($this->injectables) as $type) { // Types which are not valid names

            if (1 !== preg_match('/^' . self::NAME . '$/', $type)) {
                $html = str_replace('@inject:' . $type, $this->getInjectable($type), $html);
            }

        }

        // Conditional data blocks

        foreach (self::BLOCKS as $open => $close) {

            $html = $this->replace('/@' . $open . ':([^\r\n]*)\R(.*?)@' . $close . '/s', function (array $match) use ($open, $data): string {
                return $this->isTrue($open, trim($match[1]), $data) ? $match[2] : '';
            }, $html);

        }

        // Data values: {{key}}, {{!key}}, {{key||default}} and {{!key||default}}

        $html = $this->replace('/{{(!?)([^{}|\r\n]+?)(?:\|\|([^{}\r\n]*?))?}}/', function (array $match) use ($data): string {

            $exists = false;
            $raw = $this->getData($data, $match[2], $exists);
            $value = $this->toString($raw);

            if (isset($match[3])) { // Default value: a data key, or a string

                $value ??= $this->toString($this->getData($data, $match[3])) ?? $match[3];

            } else if ($exists && null === $raw) { // Existing null value
                $value = '';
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

        $html = $this->replace('/{{--.*?--}}/s', function (): string {
            return '';
        }, $html);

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

        switch ($block) {

            case 'hasData':
                return $this->hasData($data, $condition);

            case 'hasAnyData':

                foreach ($keys as $key) {

                    if ($this->hasData($data, $key)) {
                        return true;
                    }

                }

                return false;

            case 'hasAllData':

                foreach ($keys as $key) {

                    if (!$this->hasData($data, $key)) {
                        return false;
                    }

                }

                return true;

            case 'dataEquals':
                return $this->dataEquals($data, $condition);

            case 'dataNotEquals':
                return !$this->dataEquals($data, $condition);

        }

        return false;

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
     * @param bool $exists Set to whether the key exists, even with a null value
     * @return mixed
     */
    private function getData(array $data, string $key, bool &$exists = false): mixed
    {

        $exists = true;

        if (array_key_exists($key, $data)) {
            return $data[$key];
        }

        foreach (explode('.', $key) as $segment) {

            if (!is_array($data) || !array_key_exists($segment, $data)) {
                $exists = false;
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

        if (is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (is_int($value) || is_float($value) || $value instanceof Stringable) {
            return (string)$value;
        }

        return null;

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

        $path = $this->options['base_path'] . '/' . $relative . $this->options['file_extension'];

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

        usort($injectables, function (array $a, array $b): int { // Stable as of PHP 8.0
            return $b['priority'] <=> $a['priority'];
        });

        $return = '';

        foreach ($injectables as $injectable) {

            if ('css' === $type) {
                $return .= '<link rel="stylesheet" href="' . $this->escape($injectable['content']) . '" type="text/css" media="all" />';
            } else if ('js' === $type) {
                $return .= '<script src="' . $this->escape($injectable['content']) . '"></script>';
            } else {
                $return .= $injectable['content'];
            }

            $return .= "\n";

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
