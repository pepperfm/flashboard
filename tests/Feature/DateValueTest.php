<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Tests\Feature;

use Pepperfm\Flashboard\Core\Tables\Columns\DateColumn;
use Pepperfm\Flashboard\Support\DateValue;
use Pepperfm\Flashboard\Tests\TestCase;

final class DateValueTest extends TestCase
{
    public function test_timestamp_formats_agree_without_mutating_the_model_date(): void
    {
        $this->app['config']->set('flashboard.timezone', 'America/New_York');
        $column = DateColumn::make('created_at')->format('d.m.Y H:i')->timezone('Europe/Moscow')->toArray();
        $date = new \DateTime('2026-12-29 22:56:22+00');
        foreach ([$date, '2026-12-29T22:56:22.000000Z', '2026-12-29 22:56:22+00'] as $value) {
            $this->assertSame('30.12.2026 01:56', DateValue::format($value, $column));
        }

        $this->assertSame('22:56 +0000', $date->format('H:i O'));
    }

    public function test_calendar_dates_keep_their_day_and_unrecognized_values_pass_through(): void
    {
        $this->app['config']->set('flashboard.timezone', 'America/New_York');
        $definition = ['format' => 'd.m.Y'];
        $this->assertSame('29.12.2026', DateValue::format('2026-12-29', $definition));
        foreach ([null, '', 'not-a-date', 42] as $value) {
            $this->assertSame($value, DateValue::format($value, $definition));
        }
    }
}
