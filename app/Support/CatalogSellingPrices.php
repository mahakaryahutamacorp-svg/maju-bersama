<?php

namespace App\Support;

use App\Models\CustomerGroup;
use App\Models\PriceLevel;
use App\Models\Product;
use Illuminate\Support\Collection;

class CatalogSellingPrices
{
    /**
     * Empat harga jual katalog. Urutan ini dipakai di tabel dan lembar cetak.
     *
     * @return list<array{key: string, label: string, tone: string, group_id: int|null, level_id: int|null}>
     */
    public static function columns(): array
    {
        $groups = CustomerGroup::query()->orderBy('id')->get(['id', 'name']);
        $levels = PriceLevel::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['id', 'name', 'is_default']);

        $ecerLevelId = self::matchId($levels, ['ecer'])
            ?? $levels->firstWhere('is_default', true)?->id;

        return [
            [
                'key' => 'grosir',
                'label' => 'Grosir',
                'tone' => 'text-sky-700',
                'group_id' => self::matchId($groups, ['grosir']),
                'level_id' => self::matchId($levels, ['grosir']),
            ],
            [
                'key' => 'umum',
                'label' => 'Umum',
                'tone' => 'text-slate-700',
                'group_id' => self::matchId($groups, ['umum']),
                'level_id' => null,
            ],
            [
                'key' => 'ecer',
                'label' => 'Ecer',
                'tone' => 'text-emerald-700',
                'group_id' => null,
                'level_id' => $ecerLevelId === null ? null : (int) $ecerLevelId,
            ],
            [
                'key' => 'petani',
                'label' => 'Petani',
                'tone' => 'text-amber-700',
                'group_id' => self::matchId($groups, ['petani']),
                'level_id' => self::matchId($levels, ['petani']),
            ],
        ];
    }

    /**
     * Harga yang benar-benar dikenakan kasir untuk kolom ini.
     * Grup pelanggan didahulukan, lalu tingkat harga yang sepadan, lalu harga dasar.
     *
     * @param  array{group_id: int|null, level_id: int|null}  $column
     */
    public static function amount(Product $product, array $column): mixed
    {
        if ($column['group_id'] !== null) {
            return $product->getPriceForGroup($column['group_id']);
        }

        if ($column['level_id'] !== null) {
            return $product->getPrice($column['level_id']);
        }

        return $product->selling_price;
    }

    public static function format(mixed $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }

    /**
     * @param  list<mixed>|null  $keys  null menampilkan keempat harga.
     * @return list<array{key: string, label: string, tone: string, group_id: int|null, level_id: int|null}>
     */
    public static function selected(?array $keys): array
    {
        $columns = self::columns();

        if ($keys === null) {
            return $columns;
        }

        $allowed = collect($columns)->keyBy('key');

        return collect($keys)
            ->filter(fn (mixed $key): bool => is_string($key) && $allowed->has($key))
            ->unique()
            ->map(fn (string $key): array => $allowed->get($key))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, CustomerGroup|PriceLevel>  $rows
     * @param  list<string>  $needles
     */
    private static function matchId(Collection $rows, array $needles): ?int
    {
        $match = $rows->first(function (CustomerGroup|PriceLevel $row) use ($needles): bool {
            $name = mb_strtolower($row->name);

            foreach ($needles as $needle) {
                if (str_contains($name, $needle)) {
                    return true;
                }
            }

            return false;
        });

        return $match === null ? null : (int) $match->id;
    }
}
