<?php

declare(strict_types=1);

use DissNik\MoonShineKanBanBuilder\Components\KanBanBuilder;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use MoonShine\UI\Components\MoonShineComponent;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$fixture = $argv[1];
if (! str_starts_with($fixture, sys_get_temp_dir().'/kanban-assets-') || file_get_contents($fixture.'/proof') !== 'package-test-only') {
    exit(99);
}
require $fixture.'/src/Components/KanBanBuilder.php';
$app = new Application(dirname(__DIR__, 2));
$app->instance('config', new Repository([]));
MoonShineComponent::consoleMode();
$component = new KanBanBuilder;
$links = static fn (): array => array_map(static fn ($asset): string => $asset->getLink(), $component->getAssets());
$before = $links();
file_put_contents($fixture.'/public/js/script.js', 'updated javascript bytes');
$after = $links();
echo json_encode(['before' => $before, 'after' => $after], JSON_THROW_ON_ERROR);
