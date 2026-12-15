<?php

namespace Filafly\Icons\Carbon\Tests;

use BladeUI\Icons\Factory;
use Filafly\Icons\Carbon\CarbonIcons;
use Filafly\Icons\Carbon\Enums\Carbon;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Enums\IconSize;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\IconManager;
use Filament\Tables\View\TablesIconAlias;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

class CarbonIconsTest extends TestCase
{
    /**
     * Rich editor buttons Carbon has no distinct icon for (headings, and inserting a table
     * or grid column/row before vs after). Filament draws these with its own fi-o-* glyphs
     * (not Heroicons), which stay distinct where one Carbon icon would not.
     */
    private const UNMAPPED = [
        'forms:components.rich-editor.toolbar.h1',
        'forms:components.rich-editor.toolbar.h2',
        'forms:components.rich-editor.toolbar.h3',
        'forms:components.rich-editor.toolbar.h4',
        'forms:components.rich-editor.toolbar.h5',
        'forms:components.rich-editor.toolbar.h6',
        'forms:components.rich-editor.toolbar.grid_add_column_after',
        'forms:components.rich-editor.toolbar.grid_add_column_before',
        'forms:components.rich-editor.toolbar.table_add_column_after',
        'forms:components.rich-editor.toolbar.table_add_column_before',
        'forms:components.rich-editor.toolbar.table_add_row_after',
        'forms:components.rich-editor.toolbar.table_add_row_before',
    ];

    /**
     * Every alias Filament defines in its *IconAlias classes, read from the installed version.
     *
     * @return array<string, string> constant => alias
     */
    public static function filamentAliases(): array
    {
        $aliases = [];

        foreach (glob(dirname(__DIR__).'/vendor/filament/*/src/View/*IconAlias.php') as $file) {
            preg_match('/^namespace\s+([^;]+);/m', file_get_contents($file), $matches);
            $class = $matches[1].'\\'.basename($file, '.php');

            foreach ((new ReflectionClass($class))->getConstants() as $name => $alias) {
                $aliases[class_basename($class).'::'.$name] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * Filament's own alias normalization, or the alias unchanged on 4.0 and 4.1,
     * which have no normalizeAlias() and no renamed keys.
     */
    private static function normalize(string $alias): string
    {
        return method_exists(IconManager::class, 'normalizeAlias')
            ? IconManager::normalizeAlias($alias)
            : $alias;
    }

    /** @return array<string, string> */
    private function iconMap(): array
    {
        $property = (new ReflectionClass(CarbonIcons::class))->getProperty('iconMap');

        return $property->getValue(new CarbonIcons);
    }

    public function test_it_finds_filaments_alias_classes(): void
    {
        // Filament 4.0 defines 141; later releases add more.
        $this->assertGreaterThan(100, count(self::filamentAliases()));
    }

    public function test_every_filament_alias_is_mapped(): void
    {
        $mapped = array_map(self::normalize(...), array_keys($this->iconMap()));

        $missing = array_filter(
            self::filamentAliases(),
            fn (string $alias): bool => ! in_array(self::normalize($alias), $mapped, true) && ! in_array($alias, self::UNMAPPED, true),
        );

        $this->assertSame([], $missing, 'Filament aliases with no Carbon icon: '.implode(', ', array_keys($missing)));
    }

    public function test_every_mapped_icon_is_a_carbon_enum_case(): void
    {
        foreach ($this->iconMap() as $alias => $icon) {
            $this->assertInstanceOf(Carbon::class, $icon, "{$alias} is not mapped to a Carbon case");
        }
    }

    public function test_every_enum_case_has_an_svg_in_blade_carbon_icons(): void
    {
        $factory = app(Factory::class);
        $missing = [];

        foreach (Carbon::cases() as $case) {
            try {
                $factory->svg($case->getIconForSize(IconSize::Medium));
            } catch (\Throwable) {
                $missing[] = $case->value;
            }
        }

        $this->assertSame([], $missing, 'Enum cases with no SVG: '.implode(', ', $missing));
    }

    public function test_enum_cases_resolve_to_the_carbon_blade_prefix(): void
    {
        $this->assertSame('carbon-trash-can', Carbon::TrashCan->getIconForSize(IconSize::Small));
        $this->assertSame('carbon-search', Carbon::Search->getIconForSize(IconSize::Large));
    }

    public function test_registering_replaces_filaments_icons(): void
    {
        CarbonIcons::make()->registerIcons();

        $this->assertSame('carbon-search', FilamentIcon::resolve('panels::global-search.field'));
        $this->assertSame('carbon-trash-can', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('carbon-translate', FilamentIcon::resolve(TablesIconAlias::FILTERS_QUERY_BUILDER_CONSTRAINTS_TEXT));

        foreach (array_diff(self::filamentAliases(), self::UNMAPPED) as $constant => $alias) {
            $this->assertNotNull(FilamentIcon::resolve($alias), "{$constant} resolves to nothing");
            $this->assertStringStartsWith('carbon-', FilamentIcon::resolve($alias), "{$constant} is not a Carbon icon");
        }
    }

    public function test_the_plugin_registers_icons_when_a_panel_boots(): void
    {
        $panel = Panel::make()->id('admin')->default()->plugin(CarbonIcons::make());
        Filament::registerPanel($panel);

        $this->assertSame('filafly-filament-carbon-icons', $panel->getPlugin('filafly-filament-carbon-icons')->getId());

        $panel->boot();

        $this->assertSame('carbon-home', FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));
    }

    public function test_aliases_and_icons_can_be_overridden(): void
    {
        CarbonIcons::make()
            ->overrideAlias('actions::delete-action', Carbon::Erase)
            ->overrideIcons([Carbon::Search->value => Carbon::SearchAdvanced])
            ->registerIcons();

        $this->assertSame('carbon-erase', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('carbon-trash-can', FilamentIcon::resolve('actions::delete-action.grouped'));
        $this->assertSame('carbon-search-advanced', FilamentIcon::resolve('tables::search-field'));
    }

    #[DataProvider('styleCalls')]
    public function test_carbon_has_a_single_style(callable $call): void
    {
        $this->assertSame([], CarbonIcons::make()->getAvailableStyleNames());

        $this->expectException(InvalidArgumentException::class);

        $call(CarbonIcons::make());
    }

    public static function styleCalls(): array
    {
        return [
            'style()' => [fn (CarbonIcons $icons) => $icons->style('solid')],
            'overrideStyleForAlias()' => [fn (CarbonIcons $icons) => $icons->overrideStyleForAlias('tables::search-field', 'solid')],
        ];
    }
}
