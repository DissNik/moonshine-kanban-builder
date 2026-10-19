<?php

declare(strict_types=1);

namespace DissNik\MoonShineKanBanBuilder\Tests\Unit;

use DissNik\MoonShineKanBanBuilder\Support\KanbanConfig;
use DissNik\MoonShineKanBanBuilder\Tests\TestCase;

final class KanbanConfigTest extends TestCase
{
    public function test_invalid_transport_mode_falls_back_to_manual(): void
    {
        config()->set('moonshine-kanban-builder.transport.mode', 'invalid');

        $this->assertSame('manual', KanbanConfig::transportMode());
    }
}
