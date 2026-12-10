<?php

declare(strict_types=1);

namespace DissNik\MoonShineKanBanBuilder\Tests\Unit;

use DissNik\MoonShineKanBanBuilder\Support\KanbanColumn;
use DissNik\MoonShineKanBanBuilder\Support\KanbanItem;
use DissNik\MoonShineKanBanBuilder\Support\KanbanSnapshot;
use DissNik\MoonShineKanBanBuilder\Tests\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class KanbanSnapshotTest extends TestCase
{
    public function test_snapshot_contract_is_normalized_through_value_objects(): void
    {
        $snapshot = KanbanSnapshot::fromArray([
            'changed' => true,
            'version' => 'snapshot-v1',
            'filters' => ['search' => 'Acme'],
            'meta' => ['timestamp' => '2026-04-07T11:00:00+05:00'],
            'columns' => [
                [
                    'id' => 'new',
                    'label' => 'New',
                    'items' => [
                        [
                            'id' => 'lead-1',
                            'html' => '<div>Lead</div>',
                            'title' => 'Lead',
                            'form_url' => '/leads/form/lead-1',
                        ],
                    ],
                    'locked' => false,
                    'header_html' => '',
                ],
            ],
        ]);

        $this->assertSame([
            'changed' => true,
            'version' => 'snapshot-v1',
            'filters' => ['search' => 'Acme'],
            'meta' => ['timestamp' => '2026-04-07T11:00:00+05:00'],
            'columns' => [
                [
                    'id' => 'new',
                    'label' => 'New',
                    'items' => [
                        [
                            'title' => 'Lead',
                            'form_url' => '/leads/form/lead-1',
                            'id' => 'lead-1',
                            'html' => '<div>Lead</div>',
                        ],
                    ],
                    'locked' => false,
                    'header_html' => '',
                ],
            ],
        ], $snapshot->toArray());
    }



    public static function invalidItems(): array
    {
        return [
            'missing identity' => [['html' => '<div>Card</div>'], 'Kanban item id must not be empty.'],
            'missing markup' => [['id' => 'card-1'], 'Kanban item html must not be empty.'],
        ];
    }






}
