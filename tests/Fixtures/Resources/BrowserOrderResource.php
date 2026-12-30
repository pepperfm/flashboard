<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Fixtures\Resources;

use Pepperfm\Flashboard\Contracts\Detail\DetailContract;
use Pepperfm\Flashboard\Contracts\Forms\FormContract;
use Pepperfm\Flashboard\Contracts\Tables\TableContract;
use Pepperfm\Flashboard\Core\Detail\Entries\TextEntry;
use Pepperfm\Flashboard\Core\Forms\Fields\RichText;
use Pepperfm\Flashboard\Core\Forms\Fields\TextInput;
use Pepperfm\Flashboard\Core\Tables\Actions\TableAction;
use Pepperfm\Flashboard\Core\Tables\Columns\DateColumn;
use Pepperfm\Flashboard\Core\Tables\Columns\TextColumn;
use Pepperfm\Flashboard\Core\Tables\Filters\DateRangeFilter;
use Pepperfm\Flashboard\Core\Tables\Filters\SelectFilter;

final class BrowserOrderResource extends ValidationProbeResource
{
    public static function key(): string
    {
        return 'orders';
    }

    public static function table(TableContract $table): TableContract
    {
        return $table->columns([
            TextColumn::make('id', 'ID'),
            TextColumn::make('name', 'Order')->sortable()->searchable(),
            TextColumn::make('state', 'State'),
            DateColumn::make('occurred_on', 'Date')->format('Y-m-d'),
            TextColumn::make('reference', 'Reference'),
        ])->filters([
            SelectFilter::make('state', 'State')->options([
                ['label' => 'Draft', 'value' => 0],
                ['label' => 'Published', 'value' => 1],
            ]),
            DateRangeFilter::make('period', 'Period')->queryColumn('occurred_on'),
        ]);
    }

    public static function form(FormContract $form): FormContract
    {
        return $form->schema([
            TextInput::make('name', 'Name')->required(),
            TextInput::make('occurred_on', 'Order date')->required(),
            RichText::make('notes', 'Notes'),
        ])->rules([...self::serverRules(), 'notes' => ['nullable', 'string']]);
    }

    public static function detail(DetailContract $detail): DetailContract
    {
        return $detail->entries([TextEntry::make('name', 'Order')]);
    }

    public static function actions(): array
    {
        return [
            TableAction::view(),
            TableAction::edit(),
            TableAction::delete(),
            ['key' => 'history', 'label' => 'History', 'url' => '/admin/resources/history'],
        ];
    }
}
