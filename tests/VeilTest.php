<?php

namespace Bayfront\Veil\Tests;

use Bayfront\Veil\FileNotFoundException;
use Bayfront\Veil\TemplateRecursionException;
use Bayfront\Veil\Veil;
use InvalidArgumentException;
use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Exception\UnexpectedEncodingException;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Output\RenderedContentInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;
use voku\helper\HtmlMin;

class VeilTestStringable implements Stringable
{

    public function __toString(): string
    {
        return 'stringable';
    }

}

class VeilTestThrowingConverter extends MarkdownConverter
{

    public function __construct()
    {
        parent::__construct(new Environment());
    }

    public function convert(string $input): RenderedContentInterface
    {
        throw new UnexpectedEncodingException('Invalid');
    }

}

class VeilTest extends TestCase
{

    private string $dir;

    private Veil $veil;

    protected function setUp(): void
    {

        $this->dir = sys_get_temp_dir() . '/veil-tests-' . bin2hex(random_bytes(6));

        mkdir($this->dir);

        $this->veil = new Veil([
            'base_path' => $this->dir
        ]);

    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
    }

    private function removeDir(string $dir): void
    {

        foreach (scandir($dir) ?: [] as $item) {

            if ('.' === $item || '..' === $item) {
                continue;
            }

            $path = $dir . '/' . $item;

            is_dir($path) ? $this->removeDir($path) : unlink($path);

        }

        rmdir($dir);

    }

    /**
     * Write a template file, relative to the base path, excluding file extension.
     */
    private function file(string $name, string $content): void
    {

        $path = $this->dir . '/' . $name . '.veil.php';

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $content);

    }

    // -------------------- Options --------------------

    public function testDefaultOptions(): void
    {
        $this->assertSame('', new Veil()->getBasePath());
    }

    public function testBasePathTrailingSlashIsRemoved(): void
    {

        $this->assertSame('/path/to', new Veil(['base_path' => '/path/to/'])->getBasePath());

        $this->veil->setBasePath('/other/');
        $this->assertSame('/other', $this->veil->getBasePath());

    }

    public function testInvalidOptionType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Veil(['base_path' => 123]);
    }

    public function testInvalidFileExtension(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Veil(['file_extension' => 'php']);
    }

    public function testCustomFileExtension(): void
    {

        file_put_contents($this->dir . '/page.html', 'Custom');

        $veil = new Veil(['base_path' => $this->dir, 'file_extension' => '.html']);

        $this->assertSame('Custom', $veil->getView('page'));

    }

    // -------------------- Data values --------------------

    public function testValueIsEscaped(): void
    {
        $this->assertSame('&lt;b&gt;&quot;x&quot;&lt;/b&gt;', $this->veil->getHtml('{{name}}', ['name' => '<b>"x"</b>']));
    }

    public function testRawValueIsNotEscaped(): void
    {
        $this->assertSame('<b>x</b>', $this->veil->getHtml('{{!name}}', ['name' => '<b>x</b>']));
    }

    public function testDotNotation(): void
    {

        $data = [
            'user' => ['name' => 'John'],
            'literal.key' => 'Literal'
        ];

        $this->assertSame('John Literal', $this->veil->getHtml('{{user.name}} {{literal.key}}', $data));

    }

    public function testScalarValues(): void
    {

        $data = [
            'int' => 5,
            'float' => 1.5,
            'true' => true,
            'false' => false,
            'object' => new VeilTestStringable()
        ];

        $this->assertSame('5|1.5|1||stringable', $this->veil->getHtml('{{int}}|{{float}}|{{true}}|{{false}}|{{object}}', $data));

    }

    public function testUnknownTagsAreLeftAsIs(): void
    {

        $html = '{{missing}} {{ spaced }} {{array}} {{null}}';

        $this->assertSame($html, $this->veil->getHtml($html, ['spaced' => 'x', 'array' => [1], 'null' => null]));

    }

    public function testDefaultValueIsEscaped(): void
    {

        $data = ['name' => '<script>x</script>'];

        $this->assertSame('&lt;script&gt;x&lt;/script&gt;', $this->veil->getHtml('{{name||guest}}', $data));
        $this->assertSame('&lt;b&gt;', $this->veil->getHtml('{{missing||<b>}}', $data));

    }

    public function testRawDefaultValue(): void
    {

        $data = ['name' => '<b>John</b>'];

        $this->assertSame('<b>John</b>', $this->veil->getHtml('{{!name||guest}}', $data));
        $this->assertSame('<i>', $this->veil->getHtml('{{!missing||<i>}}', $data));

    }

    public function testDefaultValueFromData(): void
    {

        $data = ['fallback' => 'Fallback'];

        $this->assertSame('Fallback', $this->veil->getHtml('{{missing||fallback}}', $data));
        $this->assertSame('Guest', $this->veil->getHtml('{{missing||Guest}}', $data));
        $this->assertSame('', $this->veil->getHtml('{{missing||}}', $data));

    }

    public function testDataValuesAreNotCompiled(): void
    {

        $this->file('secret', 'SECRET');

        $data = [
            'a' => '@use:secret @markdown:secret @inject:css @place:x',
            'b' => '{{!c}}',
            'c' => '<script>',
            'd' => "@hasData:c\nshown\n@endHasData"
        ];

        $this->veil->inject('css', 'style.css');

        $this->assertSame(
            "@use:secret @markdown:secret @inject:css @place:x|{{!c}}|@hasData:c\nshown\n@endHasData",
            $this->veil->getHtml('{{!a}}|{{!b}}|{{!d}}', $data)
        );

    }

    // -------------------- Comments --------------------

    public function testCommentsAreRemoved(): void
    {
        $this->assertSame('ab', $this->veil->getHtml("a{{-- one\n two {{name}} @use:missing --}}b", ['name' => 'x']));
    }

    // -------------------- Files --------------------

    public function testGetView(): void
    {

        $this->file('pages/index', 'Hello, {{name}}! <?php echo count($data); ?>');

        $this->assertSame('Hello, John! 1', $this->veil->getView('pages/index', ['name' => 'John']));
        $this->assertSame('Hello, John! 1', $this->veil->getView('/pages/index', ['name' => 'John']));

    }

    public function testViewAndHtmlEcho(): void
    {

        $this->file('page', 'Page {{name}}');

        $this->expectOutputString('Page JohnHtml John');

        $this->veil->view('page', ['name' => 'John']);
        $this->veil->html('Html {{name}}', ['name' => 'John']);

    }

    public function testMissingViewThrows(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionMessage('Unable to load view: missing');
        $this->veil->getView('missing');
    }

    public function testDirectoryIsNotAView(): void
    {

        mkdir($this->dir . '/folder.veil.php');

        $this->expectException(FileNotFoundException::class);
        $this->veil->getView('folder');

    }

    public function testPathTraversalThrows(): void
    {

        $this->file('secret', 'SECRET');

        $veil = new Veil(['base_path' => $this->dir . '/views']);

        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionMessage('Invalid view path');
        $veil->getView('../secret');

    }

    public function testPathTraversalInTagIsNotIncluded(): void
    {

        $this->file('secret', 'SECRET');

        $veil = new Veil(['base_path' => $this->dir . '/views']);

        $this->assertSame('@use:../secret', $veil->getHtml('@use:../secret'));

    }

    public function testOutputBufferIsCleanedWhenViewThrows(): void
    {

        $this->file('throws', 'partial output <?php throw new \RuntimeException("Oops"); ?>');

        $level = ob_get_level();

        try {
            $this->veil->getView('throws');
            $this->fail('Expected exception');
        } catch (RuntimeException $e) {
            $this->assertSame('Oops', $e->getMessage());
        }

        $this->assertSame($level, ob_get_level());

    }

    public function testUseIncludesFilesRecursively(): void
    {

        $this->file('layout', '<main>@use:partials/nav</main>');
        $this->file('partials/nav', '<nav>{{name}} @use:partials/link</nav>');
        $this->file('partials/link', '<a>link</a>');

        $this->assertSame('<main><nav>John <a>link</a></nav></main>', $this->veil->getHtml('@use:layout', ['name' => 'John']));

    }

    public function testIncludedContentKeepsDollarAndBackslash(): void
    {

        $this->file('price', 'Price: $100 \\1 ${0}');

        $this->assertSame('Price: $100 \\1 ${0}', $this->veil->getHtml('@use:price'));

    }

    public function testSimilarFileNamesDoNotOverlap(): void
    {

        $this->file('nav', 'NAV');
        $this->file('nav-mobile', 'MOBILE');

        $this->assertSame('NAV MOBILE NAV', $this->veil->getHtml('@use:nav @use:nav-mobile @use:nav'));

    }

    public function testTagIsFollowedByPunctuationOrHtml(): void
    {

        $this->file('nav', 'NAV');

        $this->assertSame('<p>NAV</p> NAV.', $this->veil->getHtml('<p>@use:nav</p> @use:nav.'));

    }

    public function testFileIsLoadedOncePerRender(): void
    {

        $this->file('counter', '<?php $GLOBALS["veil_counter"] = ($GLOBALS["veil_counter"] ?? 0) + 1; ?>x');

        $GLOBALS['veil_counter'] = 0;

        $this->assertSame('x x x', $this->veil->getHtml('@use:counter @use:counter @use:counter'));
        $this->assertSame(1, $GLOBALS['veil_counter']);

        unset($GLOBALS['veil_counter']);

    }

    public function testSelfIncludingFileThrows(): void
    {

        $this->file('loop', 'loop @use:loop');

        $this->expectException(TemplateRecursionException::class);
        $this->veil->getView('loop');

    }

    public function testMissingIncludeThrows(): void
    {
        $this->expectException(FileNotFoundException::class);
        $this->veil->getHtml('@use:missing');
    }

    // -------------------- Markdown --------------------

    public function testMarkdownTag(): void
    {

        $this->file('content', "# Title {{name}}\n\n@use:partial");
        $this->file('partial', 'Included');

        $this->assertSame("<h1>Title John</h1>\n<p>Included</p>", $this->veil->getHtml('@markdown:content', ['name' => 'John']));

    }

    public function testMarkdown(): void
    {
        $this->assertSame("<p><strong>bold</strong></p>\n", $this->veil->markdown('**bold**'));
    }

    public function testMarkdownStripsHtmlAndUnsafeLinks(): void
    {
        $this->assertSame("\n<p>a</p>\n<p><a>x</a></p>\n", $this->veil->markdown("<div>raw</div>\n\na\n\n[x](javascript:alert(1))"));
    }

    public function testMarkdownMinify(): void
    {
        $this->assertSame('<h1>Title</h1> <p>Text</p>', $this->veil->markdown("# Title\n\nText", true));
    }

    public function testMarkdownFallbackIsEscaped(): void
    {
        $this->assertSame('&lt;b&gt;**x**&lt;/b&gt;', $this->veil->setMarkdownConverter(new VeilTestThrowingConverter())->markdown('<b>**x**</b>'));
    }

    public function testMinifyKeepsOptionalClosingTags(): void
    {
        $this->assertSame('<html><body><p>Text</p> </body></html>', $this->veil->minify("<html>\n<body>\n<p>Text</p>\n</body>\n</html>"));
    }

    public function testMarkdownCustomConverter(): void
    {

        $this->file('content', "<div>raw</div>\n\n**{{name}}**");

        $this->veil->setMarkdownConverter(new CommonMarkConverter(['html_input' => 'allow']));

        $this->assertSame("<div>raw</div>\n", $this->veil->markdown('<div>raw</div>'));
        $this->assertSame("<div>raw</div>\n<p><strong>John</strong></p>", $this->veil->getHtml('@markdown:content', ['name' => 'John']));

    }

    // -------------------- Minify --------------------

    public function testMinify(): void
    {

        $this->assertSame('<div><p>Text</p> </div>', $this->veil->minify("<div>\n    <p>Text</p>\n</div>"));
        $this->assertSame('<div><p>John</p> </div>', $this->veil->getHtml("<div>\n    <p>{{name}}</p>\n</div>", ['name' => 'John'], true));

    }

    public function testMinifyCustomInstance(): void
    {

        $htmlMin = new HtmlMin();
        $htmlMin->doRemoveOmittedHtmlTags(false);

        $this->veil->setHtmlMin($htmlMin);

        $this->assertSame('<p> Text </p>', $this->veil->minify("<p>\n    Text\n</p>"));
        $this->assertSame('<p> John </p>', $this->veil->getHtml("<p>\n    {{name}}\n</p>", ['name' => 'John'], true));

    }

    // -------------------- Sections --------------------

    public function testSections(): void
    {

        $this->file('layout', '<head>@place:head</head><body>@place:content ?@place:optional</body>');
        $this->file('page', "@section:head\n<title>T</title>\n@endsection\n@section:content\n<p>{{name}}</p>\n@endsection\n@use:layout");

        $this->assertSame('<head><title>T</title></head><body><p>John</p> </body>', $this->veil->getView('page', ['name' => 'John']));

    }

    public function testUndefinedRequiredSectionIsLeftAsIs(): void
    {
        $this->assertSame('@place:missing', $this->veil->getHtml('@place:missing'));
    }

    public function testSimilarSectionNamesDoNotOverlap(): void
    {

        $html = "@section:head\nHEAD\n@endsection @section:header\nHEADER\n@endsection\n@place:header @place:head";

        $this->assertSame('HEADER HEAD', $this->veil->getHtml($html));

    }

    public function testSectionsArePlacedInSections(): void
    {

        $html = "@section:inner\nINNER\n@endsection @section:outer\n[@place:inner]\n@endsection\n@place:outer";

        $this->assertSame('[INNER]', $this->veil->getHtml($html));

    }

    public function testSelfPlacingSectionThrows(): void
    {

        $this->expectException(TemplateRecursionException::class);
        $this->veil->getHtml("@section:loop\n@place:loop\n@endsection\n@place:loop");

    }

    public function testSectionsAreNotSharedBetweenRenders(): void
    {

        $this->assertSame('First', $this->veil->getHtml("@section:x\nFirst\n@endsection\n?@place:x"));
        $this->assertSame('', $this->veil->getHtml('?@place:x'));
        $this->assertSame('', new Veil()->getHtml('?@place:x'));

    }

    public function testWindowsLineEndings(): void
    {

        $html = "@section:x\r\nSection\r\n@endsection\r\n@place:x|@hasData:name\r\nHas\r\n@endHasData";

        $this->assertSame("Section|Has", $this->veil->getHtml($html, ['name' => 'John']));

    }

    // -------------------- Injectables --------------------

    public function testInjectables(): void
    {

        $this->veil->inject('css', 'style.css')
            ->inject('js', ['a.js', 'b.js'])
            ->inject('js', 'first.js', 10)
            ->inject('head', '<meta name="x">')
            ->inject('custom-type', 'Custom');

        $html = "@inject:css\n@inject:js\n@inject:head\n@inject:custom-type";

        $expected = '<link rel="stylesheet" href="style.css" type="text/css" media="all" />' . "\n\n"
            . '<script src="first.js"></script>' . "\n"
            . '<script src="a.js"></script>' . "\n"
            . '<script src="b.js"></script>' . "\n\n"
            . '<meta name="x">' . "\n\n"
            . 'Custom';

        $this->assertSame($expected, $this->veil->getHtml($html));

    }

    public function testInjectedUrlsAreEscaped(): void
    {

        $this->veil->inject('js', 'a.js?x=1&y="2"');

        $this->assertSame('<script src="a.js?x=1&amp;y=&quot;2&quot;"></script>', $this->veil->getHtml('@inject:js'));

    }

    public function testEmptyInjectableIsRemoved(): void
    {
        $this->assertSame('a []  b', $this->veil->getHtml('a [@inject:end_body] @inject:unknown b'));
    }

    public function testInvalidInjectableType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->veil->inject('in valid', 'x');
    }

    // -------------------- Conditional data blocks --------------------

    /**
     * @return array<string, mixed>
     */
    private function conditionalData(): array
    {
        return [
            'name' => 'John',
            'null' => null,
            'empty' => '',
            'user' => ['id' => 5, 'roles' => []],
        ];
    }

    private function block(string $open, string $close, string $condition): string
    {
        return $this->veil->getHtml("@$open:$condition\nyes\n@$close", $this->conditionalData());
    }

    public function testHasData(): void
    {

        $this->assertSame('yes', $this->block('hasData', 'endHasData', 'name'));
        $this->assertSame('yes', $this->block('hasData', 'endHasData', 'empty'));
        $this->assertSame('yes', $this->block('hasData', 'endHasData', 'user'));
        $this->assertSame('yes', $this->block('hasData', 'endHasData', 'user.roles'));
        $this->assertSame('', $this->block('hasData', 'endHasData', 'null'));
        $this->assertSame('', $this->block('hasData', 'endHasData', 'missing'));

    }

    public function testHasAnyData(): void
    {

        $this->assertSame('yes', $this->block('hasAnyData', 'endHasAnyData', 'missing|user'));
        $this->assertSame('yes', $this->block('hasAnyData', 'endHasAnyData', 'user.roles|null'));
        $this->assertSame('', $this->block('hasAnyData', 'endHasAnyData', 'missing|null'));

    }

    public function testHasAllData(): void
    {

        $this->assertSame('yes', $this->block('hasAllData', 'endHasAllData', 'name|user|user.id'));
        $this->assertSame('', $this->block('hasAllData', 'endHasAllData', 'name|null'));

    }

    public function testDataEquals(): void
    {

        $this->assertSame('yes', $this->block('dataEquals', 'endDataEquals', 'name|John'));
        $this->assertSame('yes', $this->block('dataEquals', 'endDataEquals', 'user.id|5'));
        $this->assertSame('', $this->block('dataEquals', 'endDataEquals', 'name|john'));
        $this->assertSame('', $this->block('dataEquals', 'endDataEquals', 'user|Array'));
        $this->assertSame('', $this->block('dataEquals', 'endDataEquals', 'missing|'));
        $this->assertSame('', $this->block('dataEquals', 'endDataEquals', 'name'));

    }

    public function testDataNotEquals(): void
    {

        $this->assertSame('', $this->block('dataNotEquals', 'endDataNotEquals', 'name|John'));
        $this->assertSame('yes', $this->block('dataNotEquals', 'endDataNotEquals', 'name|john'));
        $this->assertSame('yes', $this->block('dataNotEquals', 'endDataNotEquals', 'missing|x'));
        $this->assertSame('yes', $this->block('dataNotEquals', 'endDataNotEquals', 'user|Array'));

    }

    public function testNestedConditionalBlocks(): void
    {

        $html = "@hasData:name\n<p>{{name}}</p>\n@dataEquals:name|Jane\nJane\n@endDataEquals\n@endHasData";

        $this->assertSame('<p>John</p>', $this->veil->getHtml($html, ['name' => 'John']));

    }

}
