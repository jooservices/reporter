<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Unit\Template;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Exception\MappingException;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateContext;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TemplateLayerTest extends TestCase
{
    public function testATemplateKnowsWhichEnginesCanRenderIt(): void
    {
        $template = $this->template();

        self::assertSame('outpatient', $template->id);
        self::assertSame(TemplateLayout::Document, $template->layout);
        self::assertSame('php', $template->rendererId);
        self::assertTrue($template->supports('gotenberg'));
        self::assertFalse($template->supports('dompdf'));
    }

    public function testATemplateNeedsAnIdAndAtLeastOneEngine(): void
    {
        try {
            new TemplateDefinition('', 'php', TemplateLayout::Table, 'x.php', ['gotenberg']);
            self::fail('a template without an id cannot be resolved');
        } catch (ConfigurationException $failure) {
            self::assertSame('A template needs an id.', $failure->getMessage());
        }

        try {
            new TemplateDefinition('outpatient', 'php', TemplateLayout::Table, 'x.php', []);
            self::fail('a template that names no engine can never be rendered');
        } catch (ConfigurationException $failure) {
            self::assertSame(['template' => 'outpatient'], $failure->context());
        }
    }

    public function testTheRegistryResolvesRefusesDuplicatesAndNamesWhatItHas(): void
    {
        $registry = new TemplateRegistry([$this->template()]);

        self::assertSame(['outpatient'], $registry->ids());
        self::assertSame('outpatient', $registry->get('outpatient')->id);

        try {
            $registry->register($this->template());
            self::fail('two templates cannot share an id');
        } catch (ConfigurationException $failure) {
            self::assertSame(['template' => 'outpatient'], $failure->context());
        }

        try {
            $registry->get('term');
            self::fail('an unregistered template must not resolve');
        } catch (ConfigurationException $failure) {
            self::assertSame(['template' => 'term', 'registered' => 'outpatient'], $failure->context());
        }
    }

    public function testTheAssetResolverOnlyAllowsFilesInsideTheAllowedDirectories(): void
    {
        $directory = dirname(__DIR__, 2) . '/Fixtures/brand';
        $resolver = new AssetResolver([$directory]);

        self::assertFalse($resolver->allowsRemote());
        self::assertSame(
            [
                'hospital-logo.png' => $directory . '/hospital-logo.png',
                'school-logo.png' => $directory . '/school-logo.png',
            ],
            $resolver->resolve(['hospital-logo.png', 'school-logo.png']),
            'every asked-for asset is resolved, not just the first',
        );

        try {
            $resolver->resolve(['../pdf/document.php']);
            self::fail('an asset must not be able to leave its directory');
        } catch (CapabilityException $failure) {
            self::assertSame('../pdf/document.php', $failure->context()['asset']);
        }

        try {
            $resolver->resolve(['missing.png']);
            self::fail('an asset that is not there cannot be used');
        } catch (CapabilityException $failure) {
            self::assertSame('missing.png', $failure->context()['asset']);
        }
    }

    public function testTheResolverLooksInEveryAllowedDirectoryInOrder(): void
    {
        $brand = dirname(__DIR__, 2) . '/Fixtures/brand';
        $templates = dirname(__DIR__, 2) . '/Fixtures/templates';
        $resolver = new AssetResolver([$templates, $brand]);

        self::assertSame(
            [
                'logo.png' => $templates . '/logo.png',
                'school-cover.png' => $brand . '/school-cover.png',
            ],
            $resolver->resolve(['logo.png', 'school-cover.png']),
            'an asset in the second directory is found there',
        );
    }

    public function testARemoteAssetNeedsTheConsumersPermission(): void
    {
        try {
            (new AssetResolver([]))->resolve(['https://example.invalid/logo.png']);
            self::fail('a remote asset is refused unless it was allowed');
        } catch (CapabilityException $failure) {
            self::assertSame(
                ['asset' => 'https://example.invalid/logo.png'],
                $failure->context(),
            );
        }

        $allowed = new AssetResolver([], true);

        self::assertTrue($allowed->allowsRemote());
        self::assertSame(
            ['https://example.invalid/logo.png' => 'https://example.invalid/logo.png'],
            $allowed->resolve(['https://example.invalid/logo.png']),
        );
    }

    public function testTheContextEscapesEverythingATemplateReads(): void
    {
        $context = new TemplateContext(
            ['Khoa'],
            [['<b>Nội</b>', 1]],
            ['title' => '<script>alert(1)</script>', 'empty' => null, 'flag' => true, 'n' => 7],
            ['logo' => '/brand/hospital-logo.png'],
        );

        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $context->variable('title'));
        self::assertSame('', $context->variable('empty'));
        self::assertSame('true', $context->variable('flag'));
        self::assertSame('7', $context->variable('n'));
        self::assertSame('hospital-logo.png', $context->asset('logo'), 'an asset is referenced by name');
        self::assertSame('&lt;b&gt;Nội&lt;/b&gt;', $context->cell('<b>Nội</b>'));
        self::assertSame(
            '&#039;drop&#039; &quot;quoted&quot;',
            $context->cell("'drop' \"quoted\""),
            'single and double quotes are both escaped',
        );
        self::assertSame(
            "Khoa\u{FFFD}(",
            $context->cell("Khoa\xC3\x28"),
            'an invalid byte becomes the replacement character instead of emptying the cell',
        );
        self::assertSame('false', $context->cell(false));
        self::assertSame('', $context->cell(null));
        self::assertSame(1, $context->rowCount());
    }

    public function testTheContextRefusesWhatWasNeverGivenToIt(): void
    {
        $context = new TemplateContext([], [], [], []);

        try {
            $context->variable('title');
            self::fail('a template cannot read a variable nobody filled');
        } catch (MappingException $failure) {
            self::assertSame(['variable' => 'title'], $failure->context());
        }

        try {
            $context->asset('logo');
            self::fail('a template cannot reference an asset nobody resolved');
        } catch (MappingException $failure) {
            self::assertSame(['asset' => 'logo'], $failure->context());
        }
    }

    public function testTheRendererRefusesAMissingFileAndMissingVariables(): void
    {
        $renderer = new PhpTemplateRenderer();

        self::assertSame('php', $renderer->id());

        try {
            $renderer->render(
                new TemplateDefinition('x', 'php', TemplateLayout::Table, '/nonexistent.php', ['dompdf']),
                [],
                [],
                [],
                [],
            );
            self::fail('a template file that is not there cannot be rendered');
        } catch (CapabilityException $failure) {
            self::assertSame(['template' => 'x', 'path' => '/nonexistent.php'], $failure->context());
        }

        try {
            $renderer->render($this->template(['title', 'period']), [], [], ['title' => 'x'], []);
            self::fail('a template that expects a variable must not render without it');
        } catch (MappingException $failure) {
            self::assertSame(['template' => 'outpatient', 'missing' => 'period'], $failure->context());
        }
    }

    public function testAFailureInsideATemplateLeavesNoHalfRenderedOutput(): void
    {
        $path = sys_get_temp_dir() . '/jrpt-template-' . bin2hex(random_bytes(6)) . '.php';
        file_put_contents($path, '<?php throw new RuntimeException("the template failed"); ?>');
        $level = ob_get_level();

        try {
            (new PhpTemplateRenderer())->render(
                new TemplateDefinition('broken', 'php', TemplateLayout::Table, $path, ['dompdf']),
                [],
                [],
                [],
                [],
            );
            self::fail('a template that throws must not return markup');
        } catch (RuntimeException $failure) {
            self::assertSame('the template failed', $failure->getMessage());
            self::assertSame($level, ob_get_level(), 'the output buffer was closed');
        } finally {
            unlink($path);
        }
    }

    /**
     * @param list<string> $variables
     */
    private function template(array $variables = []): TemplateDefinition
    {
        return new TemplateDefinition(
            'outpatient',
            'php',
            TemplateLayout::Document,
            dirname(__DIR__, 2) . '/Fixtures/pdf/document.php',
            ['gotenberg'],
            $variables,
            ['hospital-logo.png'],
        );
    }
}
