<?php

declare(strict_types=1);

namespace Survos\DocBundle\Tests\Service;

use PHPUnit\Framework\TestCase;
use Survos\DocBundle\Service\EntityDocCollector;

final class EntityDocCollectorDotTest extends TestCase
{
    public function testDotHasOneClusterPerGroupAndOneEdgePerOwningRelation(): void
    {
        $dot = (new EntityDocCollector())->dot($this->entities());

        self::assertSame(2, substr_count($dot, 'subgraph cluster_'));

        // "Parties" ranks first: its lowest EntityMeta order (10) is below "Bills" (20).
        $parties = strpos($dot, 'label="Parties"');
        $bills = strpos($dot, 'label="Bills"');
        self::assertNotFalse($parties);
        self::assertNotFalse($bills);
        self::assertLessThan($bills, $parties);

        // Each node sits inside its group's cluster.
        self::assertLessThan(strpos($dot, '"Team" [label=<'), $parties);
        self::assertGreaterThan($bills, strpos($dot, '"Bill" [label=<'));
        self::assertStringContainsString('<u>id</u>', $dot);

        // The owning side draws the edge; the inverse side (Team.follows) adds none.
        self::assertSame(1, substr_count($dot, ' -> '));
        self::assertStringContainsString('"Bill" -> "Team" [label="team", taillabel="*", headlabel="1"];', $dot);
    }

    public function testGroupsWithoutEntityMetaFallBackToGeneral(): void
    {
        $entities = $this->entities();
        $entities[0]['group'] = null;

        self::assertSame(['Parties', 'General'], array_keys((new EntityDocCollector())->groupByGroup($entities)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entities(): array
    {
        $field = static fn (string $name, string $type, bool $pk = false): array => [
            'name' => $name, 'type' => $type, 'nullable' => false, 'pk' => $pk,
            'searchable' => false, 'sortable' => false, 'filterable' => false, 'order' => null,
        ];

        return [
            [
                'short' => 'Bill', 'group' => 'Bills', 'order' => 20, 'icon' => 'tabler:file-text',
                'fields' => [$field('id', 'integer', true), $field('title', 'string')],
                'relations' => [['name' => 'team', 'target' => 'Team', 'toMany' => false, 'cardinality' => '*:1', 'inverse' => false]],
            ],
            [
                'short' => 'Team', 'group' => 'Parties', 'order' => 10, 'icon' => null,
                'fields' => [$field('id', 'integer', true), $field('name', 'string')],
                'relations' => [['name' => 'follows', 'target' => 'Bill', 'toMany' => true, 'cardinality' => '1:*', 'inverse' => true]],
            ],
        ];
    }
}
