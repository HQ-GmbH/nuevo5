<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Nuevo5\PluginSdk\Emotion\ElementLimits;
use Nuevo5\PluginSdk\Emotion\EmotionElementDefinition;

final class SizeTableElement implements EmotionElementDefinition
{
    public function __construct(private readonly SizeTables $tables)
    {
    }

    public function xType(): string
    {
        return 'acme-size-table';
    }

    public function limits(): ElementLimits
    {
        return new ElementLimits(minCols: 2, maxRows: 4);
    }

    public function fields(array $fields): array
    {
        foreach ($fields as &$field) {
            if ($field['name'] === 'table_id') {
                $field['form'] = ['type' => 'select', 'options' => $this->tables->options(), 'required' => true];
            }
        }

        return $fields;
    }

    public function validate(array $values): array
    {
        return $this->tables->exists((int) $values['table_id']) ? [] : ['table_id' => 'not_found'];
    }
}
