<?php

declare(strict_types=1);

namespace DissNik\MoonShineKanBanBuilder\Tests\Unit;

use DissNik\MoonShineKanBanBuilder\Components\KanBanBuilder;
use DissNik\MoonShineKanBanBuilder\Support\KanbanSnapshot;
use DissNik\MoonShineKanBanBuilder\Tests\TestCase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\View\Component;
use Illuminate\View\ViewServiceProvider;
use MoonShine\AssetManager\AssetManager;
use MoonShine\AssetManager\Js;
use MoonShine\Contracts\AssetManager\AssetManagerContract;
use MoonShine\Contracts\AssetManager\AssetResolverContract;
use MoonShine\Contracts\Core\DependencyInjection\CoreContract;
use MoonShine\Contracts\Core\DependencyInjection\TranslatorContract;
use MoonShine\Core\Core;
use MoonShine\Laravel\DependencyInjection\ViewRenderer;
use MoonShine\UI\Components\FlexibleRender;
use Symfony\Component\Process\Process;

final class KanBanBuilderTest extends TestCase
{
    private string $temporary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useAppPath(dirname(__DIR__, 2).'/src');
        $this->temporary = sys_get_temp_dir().'/kanban-render-'.bin2hex(random_bytes(12));
        mkdir($this->temporary, 0700);
        config(['view.compiled' => $this->temporary, 'view.paths' => [], 'app.locale' => 'en', 'app.fallback_locale' => 'en']);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        $this->app->register(FilesystemServiceProvider::class);
        $this->app->register(ViewServiceProvider::class);
        $this->app->register(TranslationServiceProvider::class);
        $ui = dirname((new \ReflectionClass(Core::class))->getFileName(), 3).'/UI/resources/views';
        $this->app['view']->addNamespace('moonshine', $ui);
        $this->app['view']->addNamespace('moonshine-kanban-builder', dirname(__DIR__, 2).'/resources/views');
        $this->app['blade.compiler']->componentNamespace('MoonShine\\UI\\Components', 'moonshine');
        $resolver = $this->createStub(AssetResolverContract::class);
        $assets = new AssetManager($resolver);
        $translator = $this->createStub(TranslatorContract::class);
        $translator->method('get')->willReturnCallback(static fn (string $key): string => $key);
        $core = $this->createStub(CoreContract::class);
        $core->method('getContainer')->willReturnCallback(fn (string $key) => $key === AssetManagerContract::class ? $assets : $this->app->make($key));
        $core->method('getRenderer')->willReturn(new ViewRenderer);
        $core->method('getTranslator')->willReturn($translator);
        $this->app->instance(CoreContract::class, $core);
        Core::setInstance(static fn () => app(CoreContract::class));
    }

    protected function tearDown(): void
    {
        try {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication(null);
            Component::flushCache();
            Component::forgetFactory();
            (new Filesystem)->deleteDirectory($this->temporary);
        } finally {
            parent::tearDown();
        }
    }

    public function test_real_component_renders_config_slots_and_scoped_drag_hosts_repeatedly(): void
    {
        $component = KanBanBuilder::make()
            ->columnReorderUrl('/columns/reorder')
            ->snapshot(['columns' => [['id' => 'stage-a', 'label' => 'Stage', 'items' => []]]])
            ->afterColumns(fn (): array => [FlexibleRender::make('<button data-fixture-after>Добавить</button>')]);
        $html = (string) $component;
        self::assertSame($html, (string) $component);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $board = $this->boardFromXPath($xpath);
        self::assertSame('/columns/reorder', $board['columnReorderUrl']);
        self::assertSame('ordered_column_ids', $board['columnReorderRequest']['orderedColumnIds']);
        self::assertSame('stage-a', $board['initialSnapshot']['columns'][0]['id']);
        self::assertSame(1, $xpath->query('//*[@data-fixture-after]')->length);
        self::assertSame(1, $xpath->query('//*[@x-ref="columns"]')->length);
        self::assertSame(1, $xpath->query('//*[@x-init="initBoardScroll($el)"]')->length);
        self::assertSame(1, $xpath->query('//*[@*[name()=":data-column-id"]]')->length);
        self::assertSame(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " kanban-column-header--reorderable ")]')->length);
    }

    public function test_real_component_inherits_transport_configuration_on_repeated_render(): void
    {
        config()->set('moonshine-kanban-builder.transport.mode', 'polling');
        config()->set('moonshine-kanban-builder.transport.polling.interval', 9000);
        config()->set('moonshine-kanban-builder.transport.signals.refresh', 'fixture:refresh');
        config()->set('moonshine-kanban-builder.events.reorder_refresh', ['fixture:reordered']);

        $component = KanBanBuilder::make();
        foreach ([1, 2] as $attempt) {
            $board = $this->renderedBoard($component);
            self::assertSame('polling', $board['transport']['mode']);
            self::assertSame(9000, $board['transport']['polling']['interval']);
            self::assertSame('fixture:refresh', $board['transport']['signals']['refresh']);
            self::assertSame(['fixture:reordered'], $board['transport']['events']['reorderRefresh']);
        }
    }

    public function test_fluent_snapshot_and_sync_configuration_reach_the_real_renderer_repeatedly(): void
    {
        $component = KanBanBuilder::make()
            ->snapshot(new KanbanSnapshot(columns: [], version: 'snapshot-v1'))
            ->snapshotUrl('/kanban/snapshot')
            ->reorderUrl('/kanban/reorder')
            ->refreshEvents(['fixture:refresh', ''])
            ->transportMode('polling')
            ->pollInterval(7000)
            ->cardClickEvent('fixture:card-open');

        foreach ([1, 2] as $attempt) {
            $board = $this->renderedBoard($component);
            self::assertSame([
                'changed' => true,
                'version' => 'snapshot-v1',
                'filters' => [],
                'meta' => [],
                'columns' => [],
            ], $board['initialSnapshot']);
            self::assertSame('/kanban/snapshot', $board['snapshotUrl']);
            self::assertSame('/kanban/reorder', $board['reorderUrl']);
            self::assertSame(['fixture:refresh'], $board['refreshEvents']);
            self::assertSame('polling', $board['transport']['mode']);
            self::assertSame(7000, $board['transport']['polling']['interval']);
            self::assertSame('fixture:card-open', $board['cardClickEvent']);
        }
    }

    /** @return array<string, mixed> */
    private function renderedBoard(KanBanBuilder $component): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.(string) $component);

        return $this->boardFromXPath(new \DOMXPath($dom));
    }

    /** @return array<string, mixed> */
    private function boardFromXPath(\DOMXPath $xpath): array
    {
        $host = $xpath->query('//*[@x-data]')->item(0);
        self::assertNotNull($host);
        preg_match("/^kanbanBoard\\(JSON\\.parse\\('(.+)'\\)\\)$/s", $host->getAttribute('x-data'), $match);
        self::assertNotEmpty($match[1] ?? null);

        return json_decode(json_decode('"'.$match[1].'"', true, flags: JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_published_asset_urls_match_the_actual_content_hash_and_keep_other_assets(): void
    {
        $component = KanBanBuilder::make();
        $assets = $component->getAssets();
        $links = array_map(static fn ($asset): string => $asset->getLink(), $assets);
        foreach (['js/script.js', 'css/stylesheet.css'] as $path) {
            $expected = 'vendor/moonshine-kanban-builder/'.$path.'?v='.substr(hash_file('sha256', dirname(__DIR__, 2).'/public/'.$path), 0, 12);
            self::assertSame(1, count(array_filter($links, static fn (string $link): bool => $link === $expected)));
        }
        $component->pushAssets([Js::make('fixture-neighbour.js')]);
        $links = array_map(static fn ($asset): string => $asset->getLink(), $component->getAssets());
        self::assertContains('fixture-neighbour.js', $links);
    }

    public function test_replacing_only_javascript_bytes_changes_its_url_on_the_same_component(): void
    {
        $fixture = sys_get_temp_dir().'/kanban-assets-'.bin2hex(random_bytes(12));
        mkdir($fixture.'/src/Components', 0700, true);
        mkdir($fixture.'/public/js', 0700, true);
        mkdir($fixture.'/public/css', 0700, true);
        file_put_contents($fixture.'/proof', 'package-test-only');
        file_put_contents($fixture.'/public/js/script.js', 'initial javascript bytes');
        file_put_contents($fixture.'/public/css/stylesheet.css', 'unchanged stylesheet bytes');
        copy(dirname(__DIR__, 2).'/src/Components/KanBanBuilder.php', $fixture.'/src/Components/KanBanBuilder.php');
        $process = new Process([PHP_BINARY, dirname(__DIR__).'/Support/asset-revision-worker.php', $fixture]);
        $process->setTimeout(10);
        try {
            $process->mustRun();
            $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $byPath = static function (array $links): array {
                $paths = [];
                foreach ($links as $link) {
                    $paths[parse_url($link, PHP_URL_PATH)] = $link;
                }

                return $paths;
            };
            $before = $byPath($result['before']);
            $after = $byPath($result['after']);
            $javascript = 'vendor/moonshine-kanban-builder/js/script.js';
            $stylesheet = 'vendor/moonshine-kanban-builder/css/stylesheet.css';
            self::assertArrayHasKey($javascript, $before);
            self::assertArrayHasKey($stylesheet, $before);
            self::assertNotSame($before[$javascript], $after[$javascript]);
            self::assertSame($before[$stylesheet], $after[$stylesheet]);
        } finally {
            $process->stop(0);
            (new Filesystem)->deleteDirectory($fixture);
        }
    }
}
