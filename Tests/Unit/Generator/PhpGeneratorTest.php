<?php

declare(strict_types=1);

namespace SFC\Staticfilecache\Tests\Unit\Generator;

use SFC\Staticfilecache\Generator\PhpGenerator;
use SFC\Staticfilecache\Service\DateTimeService;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;
use TYPO3\CMS\Fluid\ViewHelpers\Format\DateViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolver;
use TYPO3Fluid\Fluid\View\TemplateView;

/**
 * PhpGeneratorTest.
 *
 * @internal
 * @coversNothing
 */
final class PhpGeneratorTest extends AbstractGeneratorTest
{
    private string $lastGeneratedFile = '';

    public function testGenerateDoNothingIfDisabled(): void
    {
        $this->setExtensionConfiguration(['enableGeneratorPhp' => '0']);
        $fileName = $this->createTemporaryDirectory() . 'index.html';

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory());
        $generator->generate($this->getCreateEvent($fileName));

        self::assertNull($this->assignedVariables);
        self::assertFileDoesNotExist($fileName . '.php');
    }

    public function testGenerateWriteRenderedTemplate(): void
    {
        $this->setExtensionConfiguration([
            'enableGeneratorPhp' => '1',
            'validHtaccessHeaders' => 'X-Custom',
            'debugHeaders' => '1',
        ]);
        $_SERVER['REQUEST_URI'] = '/page/';
        $fileName = $this->createTemporaryDirectory() . 'index.html';
        $response = $this->getResponse('<html>Php</html>', ['X-Custom' => "it's"]);

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory('<?php echo "x";'));
        $generator->generate($this->getCreateEvent($fileName, $response, 500));

        self::assertStringEqualsFile($fileName . '.php', '<?php echo "x";');
        self::assertSame([
            'expires' => (new DateTimeService())->getCurrentTime() + 500,
            'sendCacheControlHeaderRedirectAfterCacheTimeout' => false,
            'headers' => [
                "'X-Custom:it\\'s'",
                "'Content-Type:text/html; charset=utf-8'",
                "'X-SFC-State:StaticFileCache - via PhpGenerator'",
            ],
            'requestUri' => "'/page/'",
            'body' => "'manipulated:<html>Php</html>'",
        ], $this->assignedVariables);
    }

    public function testGenerateLimitHeaderValues(): void
    {
        $this->setExtensionConfiguration([
            'enableGeneratorPhp' => '1',
            'validHtaccessHeaders' => 'X-SFC-Tags',
            'maxHeaderSize' => '25',
            'headerSizeBuffer' => '1',
        ]);
        $_SERVER['REQUEST_URI'] = '/page/';
        $fileName = $this->createTemporaryDirectory() . 'index.html';
        $response = $this->getResponse('<html>Php</html>', ['X-SFC-Tags' => ['pageId_1', 'tt_content_2', 'sys_file_3']]);

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory('<?php echo "x";'));
        $generator->generate($this->getCreateEvent($fileName, $response, 500));

        self::assertContains("'X-SFC-Tags:pageId_1, tt_content_2'", $this->assignedVariables['headers']);
    }

    public function testGenerateUseAccessTimeout(): void
    {
        $this->setExtensionConfiguration(['enableGeneratorPhp' => '1', 'htaccessTimeout' => '60']);

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory());
        $generator->generate($this->getCreateEvent($this->createTemporaryDirectory() . 'index.html', null, 500));

        self::assertSame((new DateTimeService())->getCurrentTime() + 60, $this->assignedVariables['expires']);
    }

    public function testDefaultTemplateName(): void
    {
        $this->setExtensionConfiguration();
        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory());

        self::assertSame(
            'EXT:staticfilecache/Resources/Private/Templates/Php.html',
            (new \ReflectionMethod($generator, 'getTemplateName'))->invoke($generator)
        );
    }

    public function testCustomTemplateName(): void
    {
        $this->setExtensionConfiguration(['enableGeneratorPhp' => '1', 'phpTemplateName' => 'fileadmin/Php.html']);

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory());
        $generator->generate($this->getCreateEvent($this->createTemporaryDirectory() . 'index.html'));

        self::assertStringEndsWith('/fileadmin/Php.html', (string) $this->renderedTemplate);
    }

    public function testRemoveFile(): void
    {
        $fileName = $this->createTemporaryDirectory() . 'index.html';
        file_put_contents($fileName . '.php', 'content');

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getViewFactory());
        $generator->remove($this->getRemoveEvent($fileName));

        self::assertFileDoesNotExist($fileName . '.php');
    }

    /**
     * Security: TYPO3 ignores the fragment of the request target when it resolves the page,
     * but the raw REQUEST_URI (incl. "#...") is written into a single-quoted PHP string.
     */
    public function testRequestUriCanNotInjectPhpCode(): void
    {
        $_SERVER['REQUEST_URI'] = "/about-us#');}print('POC_'.(6*7));if(0){header('";

        $output = $this->generateAndExecute($this->getResponse('<html>Page</html>'));

        self::assertStringNotContainsString('POC_42', $output);
        self::assertStringContainsString("header('Location: ' . '/about-us');", (string) file_get_contents($this->lastGeneratedFile));
        self::assertStringContainsString('manipulated:<html>Page</html>', $output);
    }

    /**
     * Security: a backslash in a header value must not break out of the PHP string.
     */
    public function testHeaderValueCanNotInjectPhpCode(): void
    {
        $_SERVER['REQUEST_URI'] = '/about-us';

        $output = $this->generateAndExecute($this->getResponse('<html>Page</html>', [
            'X-Custom' => '\\\');print("HDR_".(6*7));//',
        ]));

        self::assertStringNotContainsString('HDR_42', $output);
        self::assertStringContainsString('manipulated:<html>Page</html>', $output);
    }

    /**
     * Security: the page content (e.g. from an editor via the "HTML" content element) is written unescaped after "?>".
     */
    public function testBodyCanNotInjectPhpCode(): void
    {
        $_SERVER['REQUEST_URI'] = '/about-us';

        $output = $this->generateAndExecute($this->getResponse("<html><?php print('BODY_'.(6*7)); ?></html>"));

        self::assertStringNotContainsString('BODY_42', $output);
    }

    /**
     * Render the real Php.html template, write the PHP file and execute it in a separate PHP process.
     */
    private function generateAndExecute(\Psr\Http\Message\ResponseInterface $response): string
    {
        $this->setExtensionConfiguration([
            'enableGeneratorPhp' => '1',
            'sendCacheControlHeaderRedirectAfterCacheTimeout' => '1',
            'validHtaccessHeaders' => 'X-Custom',
        ]);
        $fileName = $this->createTemporaryDirectory() . 'index.html';

        $generator = new PhpGenerator($this->getEventDispatcher(), $this->getTemplateViewFactory());
        $generator->generate($this->getCreateEvent($fileName, $response, 3600));

        self::assertFileExists($fileName . '.php');
        $this->lastGeneratedFile = $fileName . '.php';
        exec(escapeshellarg(PHP_BINARY) . ' -n -f ' . escapeshellarg($fileName . '.php') . ' 2>&1', $lines, $exitCode);
        $output = implode("\n", $lines);
        self::assertSame(0, $exitCode, "Generated PHP file is not executable: " . $output . "\n" . file_get_contents($fileName . ".php"));

        return $output;
    }

    /**
     * View factory that renders the real Php.html template with Fluid.
     */
    private function getTemplateViewFactory(): ViewFactoryInterface
    {
        return new class implements ViewFactoryInterface {
            public function create(ViewFactoryData $data): ViewInterface
            {
                $view = new TemplateView();
                $renderingContext = $view->getRenderingContext();
                $renderingContext->setViewHelperResolver(new class extends ViewHelperResolver {
                    public function createViewHelperInstanceFromClassName(string $viewHelperClassName): ViewHelperInterface
                    {
                        if (DateViewHelper::class === $viewHelperClassName) {
                            return new DateViewHelper(new Context());
                        }

                        return parent::createViewHelperInstanceFromClassName($viewHelperClassName);
                    }
                });
                $renderingContext->getViewHelperResolver()->addNamespace('f', 'TYPO3\\CMS\\Fluid\\ViewHelpers');
                $renderingContext->getTemplatePaths()->setTemplatePathAndFilename(
                    \dirname(__DIR__, 3) . '/Resources/Private/Templates/Php.html'
                );

                return new FluidViewAdapter($view);
            }
        };
    }
}
