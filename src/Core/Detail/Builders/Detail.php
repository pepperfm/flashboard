<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Core\Detail\Builders;

use Pepperfm\Flashboard\Contracts\Actions\ActionContract;
use Pepperfm\Flashboard\Contracts\Schema\KeyedSchemaNodeContract;
use Pepperfm\Flashboard\Contracts\Detail\FormattableDetailContract;
use Pepperfm\Flashboard\Core\Detail\Entries\TextEntry;
use Pepperfm\Flashboard\Core\Detail\Normalization\DetailSchemaNormalizer;
use Pepperfm\Flashboard\Support\Schema\SchemaNodeNormalizer;

final class Detail implements FormattableDetailContract
{
    /**
     * @var list<array<string, mixed>|KeyedSchemaNodeContract>
     */
    private array $sections = [];

    /**
     * @var list<array<string, mixed>|KeyedSchemaNodeContract>
     */
    private array $entries = [];

    /**
     * @var list<ActionContract|array<string, mixed>>
     */
    private array $actions = [];

    /**
     * @var list<ActionContract|array<string, mixed>>
     */
    private array $headerActions = [];

    public static function make(): self
    {
        return new self();
    }

    public function sections(array $sections): static
    {
        $this->sections = $sections;

        return $this;
    }

    public function entries(array $entries): static
    {
        $this->entries = $entries;

        return $this;
    }

    public function actions(array $actions): static
    {
        $this->actions = $actions;

        return $this;
    }

    public function headerActions(array $headerActions): static
    {
        $this->headerActions = $headerActions;

        return $this;
    }

    /**
     * Keep callbacks outside the public schema, matching its last-definition-wins order.
     *
     * @return array<string, \Closure>
     */
    public function stateFormatters(): array
    {
        $entries = $this->entries;
        foreach ($this->sections as $section) {
            $schema = SchemaNodeNormalizer::normalizeNode($section)['schema'] ?? [];
            if (is_array($schema)) {
                array_push($entries, ...array_values($schema));
            }
        }

        $formatters = [];
        foreach ($entries as $entry) {
            $key = SchemaNodeNormalizer::normalizeKeyedNode($entry)['key'] ?? '';
            $formatters[$key] = $entry instanceof TextEntry ? $entry->stateFormatter() : null;
        }

        return array_filter($formatters);
    }

    public function toArray(): array
    {
        return new DetailSchemaNormalizer()->normalize([
            'sections' => $this->sections,
            'entries' => $this->entries,
            'actions' => $this->normalizeActions($this->actions),
            'header_actions' => $this->normalizeActions($this->headerActions),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entrySchema(): array
    {
        return (array) $this->toArray()['entries'];
    }

    /**
     * @param list<ActionContract|array<string, mixed>> $actions
     *
     * @return list<array<string, mixed>>
     */
    private function normalizeActions(array $actions): array
    {
        return array_values(array_map(
            static fn(ActionContract|array $action
            ): array => $action instanceof ActionContract ? $action->toArray() : $action,
            $actions,
        ));
    }
}
