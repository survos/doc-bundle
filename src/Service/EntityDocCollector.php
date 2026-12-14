<?php

declare(strict_types=1);

namespace Survos\DocBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Survos\FieldBundle\Registry\EntityMetaRegistry;
use Symfony\Component\PropertyInfo\PropertyDescriptionExtractorInterface;

/**
 * Gathers entity docs into plain arrays the doc commands render, plus a Mermaid ER
 * diagram of the schema.
 *
 * When field-bundle's EntityMetaRegistry is available (it almost always is) it
 * drives the curated, described entity list; Doctrine supplies field/relation
 * structure. Without it, we fall back to Doctrine's full metadata enriched by
 * reflecting #[EntityMeta] directly when Doctrine ORM is installed in the host app.
 */
final class EntityDocCollector
{
    private const ENTITY_META_ATTRIBUTE = 'Survos\\FieldBundle\\Attribute\\EntityMeta';
    private const FIELD_ATTRIBUTE = 'Survos\\FieldBundle\\Attribute\\Field';
    private const DEFAULT_GROUP = 'General';
    private const DEFAULT_ORDER = 100;

    // Doctrine ClassMetadata association types, as stored in the mapping's 'type' key.
    private const ONE_TO_ONE = 1;
    private const MANY_TO_ONE = 2;
    private const MANY_TO_MANY = 8;

    public function __construct(
        private readonly ?EntityManagerInterface $em = null,
        private readonly ?EntityMetaRegistry $registry = null,
        private readonly ?PropertyDescriptionExtractorInterface $descriptions = null,
    ) {
    }

    /**
     * @return list<array{
     *   class: string, short: string, table: string,
     *   label: ?string, description: ?string, group: ?string, code: ?string,
     *   icon: ?string, order: int,
     *   api: bool, meili: bool,
     *   ids: list<string>,
     *   fields: list<array{name: string, type: string, nullable: bool, pk: bool, description: ?string,
     *     searchable: bool, sortable: bool, filterable: bool, order: ?int}>,
     *   relations: list<array{name: string, target: string, toMany: bool, cardinality: string, inverse: bool}>
     * }>
     */
    public function collect(): array
    {
        if (null === $this->em) {
            return []; // no EntityManager service (app without Doctrine)
        }

        $entities = [];
        // Drive the list from Doctrine (the entities actually mapped in this app);
        // the registry only enriches each one with description/group/etc.
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $cm) {
            if ($cm->isMappedSuperclass || $cm->isEmbeddedClass) {
                continue;
            }
            $class = $cm->getName();

            $ids = $cm->getIdentifierFieldNames();

            $fields = [];
            foreach ($cm->getFieldNames() as $field) {
                $fields[] = [
                    'name' => $field,
                    'type' => (string) $cm->getTypeOfField($field),
                    'nullable' => $cm->isNullable($field),
                    'pk' => in_array($field, $ids, true),
                    'description' => $this->descriptions?->getShortDescription($class, $field) ?: null,
                ] + $this->fieldMeta($class, $field);
            }

            $relations = [];
            foreach ($cm->getAssociationMappings() as $name => $mapping) {
                $name = (string) $name;
                $relations[] = [
                    'name' => $name,
                    'target' => $this->shortName($cm->getAssociationTargetClass($name)),
                    'toMany' => $cm->isCollectionValuedAssociation($name),
                    'cardinality' => $this->cardinality((int) $mapping['type']),
                    'inverse' => $cm->isAssociationInverseSide($name),
                ];
            }

            $meta = $this->meta($class);
            $entities[] = [
                'class' => $class,
                'short' => $this->shortName($class),
                'table' => $cm->getTableName(),
                'label' => $meta['label'],
                'description' => $meta['description'],
                'group' => $meta['group'],
                'code' => $meta['code'],
                'icon' => $meta['icon'],
                'order' => $meta['order'],
                'api' => $meta['api'],
                'meili' => $meta['meili'],
                'ids' => $ids,
                'fields' => $fields,
                'relations' => $relations,
            ];
        }

        usort($entities, static fn (array $a, array $b): int => strcmp($a['short'], $b['short']));

        return $entities;
    }

    /**
     * A Mermaid erDiagram of the schema: an attribute block per entity plus one
     * relationship line per association (deduped across owning/inverse sides).
     *
     * @param list<array<string, mixed>> $entities
     */
    public function mermaid(array $entities): string
    {
        $known = array_column($entities, null, 'short');

        $lines = ['erDiagram'];
        foreach ($entities as $entity) {
            $lines[] = sprintf('  %s {', $entity['short']);
            foreach ($entity['fields'] as $field) {
                $lines[] = sprintf(
                    '    %s %s%s',
                    $this->mermaidType($field['type']),
                    $field['name'],
                    $field['pk'] ? ' PK' : ''
                );
            }
            $lines[] = '  }';
        }

        $seen = [];
        foreach ($entities as $entity) {
            foreach ($entity['relations'] as $relation) {
                if (!isset($known[$relation['target']])) {
                    continue; // target isn't a documented entity (e.g. a third-party class)
                }
                $key = $this->relationKey($entity['short'], $relation['target'], $relation['name']);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $lines[] = sprintf(
                    '  %s %s %s : "%s"',
                    $entity['short'],
                    $relation['toMany'] ? '||--o{' : '}o--||',
                    $relation['target'],
                    $relation['name']
                );
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Entities bucketed by EntityMeta group. Groups are ordered by the lowest
     * EntityMeta order among their entities, then by name; entities within a
     * group by order, then by short name.
     *
     * @param list<array<string, mixed>> $entities
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function groupByGroup(array $entities): array
    {
        usort($entities, static fn (array $a, array $b): int => [$a['order'] ?? self::DEFAULT_ORDER, $a['short']] <=> [$b['order'] ?? self::DEFAULT_ORDER, $b['short']]);

        $groups = [];
        $rank = [];
        foreach ($entities as $entity) {
            $group = $entity['group'] ?? null;
            $group = is_string($group) && '' !== $group ? $group : self::DEFAULT_GROUP;
            $groups[$group][] = $entity;
            $rank[$group] = min($rank[$group] ?? PHP_INT_MAX, $entity['order'] ?? self::DEFAULT_ORDER);
        }

        uksort($groups, static fn (string $a, string $b): int => [$rank[$a], $a] <=> [$rank[$b], $b]);

        return $groups;
    }

    /**
     * A Graphviz digraph of the schema: one cluster per EntityMeta group, one
     * record-like node per entity listing its fields, and one edge per association
     * with its cardinality at each end. Inverse sides are skipped, since the owning
     * side already draws the edge.
     *
     * @param list<array<string, mixed>> $entities
     */
    public function dot(array $entities): string
    {
        $known = array_column($entities, null, 'short');

        $lines = [
            'digraph entities {',
            '  graph [rankdir=LR, fontname="Helvetica", fontsize=12, nodesep=0.4, ranksep=1.2, compound=true];',
            '  node [shape=plain, fontname="Helvetica", fontsize=10];',
            '  edge [fontname="Helvetica", fontsize=9, color="#555555", arrowhead=none, arrowtail=none, dir=both];',
        ];

        $i = 0;
        foreach ($this->groupByGroup($entities) as $group => $members) {
            $lines[] = sprintf('  subgraph cluster_%d {', $i++);
            $lines[] = sprintf('    label=%s; style="rounded,filled"; fillcolor="#f6f8fa"; color="#d0d7de"; fontsize=14;', $this->dotString($group));
            foreach ($members as $entity) {
                $lines[] = sprintf('    %s [label=<%s>];', $this->dotString($entity['short']), $this->dotNodeLabel($entity));
            }
            $lines[] = '  }';
        }

        $seen = [];
        foreach ($entities as $entity) {
            foreach ($entity['relations'] as $relation) {
                if (!isset($known[$relation['target']])) {
                    continue;
                }
                if ($relation['inverse'] ?? false) {
                    continue;
                }
                $key = $this->relationKey($entity['short'], $relation['target'], $relation['name']);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                [$tail, $head] = explode(':', $relation['cardinality'] ?? ($relation['toMany'] ? '1:*' : '*:1'));
                $lines[] = sprintf(
                    '  %s -> %s [label=%s, taillabel=%s, headlabel=%s];',
                    $this->dotString($entity['short']),
                    $this->dotString($relation['target']),
                    $this->dotString($relation['name']),
                    $this->dotString($tail),
                    $this->dotString($head)
                );
            }
        }

        $lines[] = '}';

        return implode("\n", $lines)."\n";
    }

    /**
     * @param array<string, mixed> $entity
     */
    private function dotNodeLabel(array $entity): string
    {
        $rows = [sprintf(
            '<tr><td bgcolor="#24292f" colspan="2"><font color="white"><b>%s</b></font></td></tr>',
            htmlspecialchars($entity['short'], ENT_XML1)
        )];
        foreach ($entity['fields'] as $field) {
            $name = htmlspecialchars($field['name'], ENT_XML1);
            $rows[] = sprintf(
                '<tr><td align="left">%s</td><td align="left"><font color="#57606a">%s</font></td></tr>',
                $field['pk'] ? '<u>'.$name.'</u>' : $name,
                htmlspecialchars($field['type'].($field['nullable'] ? '?' : ''), ENT_XML1)
            );
        }

        return '<table border="0" cellborder="1" cellspacing="0" cellpadding="3" bgcolor="white">'.implode('', $rows).'</table>';
    }

    private function dotString(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }

    private function cardinality(int $type): string
    {
        return match ($type) {
            self::ONE_TO_ONE => '1:1',
            self::MANY_TO_ONE => '*:1',
            self::MANY_TO_MANY => '*:*',
            default => '1:*',
        };
    }

    /**
     * The #[Field] flags of a property, when field-bundle is installed and the
     * property carries the attribute. An order left at its default counts as unset.
     *
     * @return array{searchable: bool, sortable: bool, filterable: bool, order: ?int}
     */
    private function fieldMeta(string $class, string $property): array
    {
        $none = ['searchable' => false, 'sortable' => false, 'filterable' => false, 'order' => null];
        if (!class_exists(self::FIELD_ATTRIBUTE) || !property_exists($class, $property)) {
            return $none;
        }
        $attributes = (new \ReflectionProperty($class, $property))->getAttributes(self::FIELD_ATTRIBUTE);
        if ([] === $attributes) {
            return $none;
        }
        $field = $attributes[0]->newInstance();

        return [
            'searchable' => $field->searchable,
            'sortable' => $field->sortable,
            'filterable' => $field->filterable,
            'order' => self::DEFAULT_ORDER === $field->order ? null : $field->order,
        ];
    }

    /**
     * Human metadata for an entity: from the field-bundle registry when present,
     * otherwise from a reflected #[EntityMeta] attribute.
     *
     * @return array{label: ?string, description: ?string, group: ?string, code: ?string, icon: ?string, order: int, api: bool, meili: bool}
     */
    private function meta(string $class): array
    {
        $descriptor = $this->registry?->get($class);
        if (null !== $descriptor) {
            return [
                'label' => $descriptor->label ?: null,
                'description' => $descriptor->description,
                'group' => $descriptor->group ?: null,
                'code' => $descriptor->code ?: null,
                'icon' => $descriptor->icon,
                'order' => $descriptor->order,
                'api' => $descriptor->hasApiResource,
                'meili' => $descriptor->hasMeiliIndex,
            ];
        }

        $attr = $this->reflectedEntityMeta($class);

        return [
            'label' => $attr['label'] ?? null,
            'description' => $attr['description'] ?? null,
            'group' => $attr['group'] ?? null,
            'code' => null,
            'icon' => $attr['icon'] ?? null,
            'order' => $attr['order'] ?? self::DEFAULT_ORDER,
            'api' => false,
            'meili' => false,
        ];
    }

    /**
     * @return array{label?: ?string, description?: ?string, group?: ?string, icon?: ?string, order?: int}
     */
    private function reflectedEntityMeta(string $class): array
    {
        if (!class_exists(self::ENTITY_META_ATTRIBUTE)) {
            return [];
        }
        $attributes = (new \ReflectionClass($class))->getAttributes(self::ENTITY_META_ATTRIBUTE);
        if ([] === $attributes) {
            return [];
        }
        $meta = $attributes[0]->newInstance();

        return [
            'label' => $meta->label ?? null,
            'description' => $meta->description ?? null,
            'group' => $meta->group ?? null,
            'icon' => $meta->icon ?? null,
            'order' => $meta->order ?? self::DEFAULT_ORDER,
        ];
    }

    private function relationKey(string $from, string $to, string $name): string
    {
        $pair = [$from, $to];
        sort($pair);

        return $pair[0].'|'.$pair[1].'|'.$name;
    }

    private function mermaidType(string $type): string
    {
        // Mermaid attribute types must be a single token.
        return preg_replace('/[^A-Za-z0-9_]/', '_', $type) ?: 'mixed';
    }

    private function shortName(string $class): string
    {
        $pos = strrpos($class, '\\');

        return false === $pos ? $class : substr($class, $pos + 1);
    }
}
