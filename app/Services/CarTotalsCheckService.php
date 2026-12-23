<?php

namespace App\Services;

use App\Http\Controllers\AccountingController;
use App\Models\Car;
use Illuminate\Support\Facades\DB;

/**
 * Compares the stored car totals with the totals of their own price fields,
 * and fixes the ones the user picked (sale fixes also move the client debt).
 */
class CarTotalsCheckService
{
    public function __construct(private CarService $carService) {}

    /** @return array{checked:int, rows:array<int,array<string,mixed>>} */
    public function check(int $ownerId): array
    {
        $rows = [];
        $checked = 0;

        foreach (Car::with('client')->where('owner_id', $ownerId)->orderBy('id')->lazyById(200) as $car) {
            $checked++;
            foreach (['purchase', 'sale'] as $kind) {
                if ($row = $this->mismatch($car, $kind)) {
                    $rows[] = $row;
                }
            }
        }

        return ['checked' => $checked, 'rows' => $rows];
    }

    /**
     * @param  array<int,array{id:int,kind:string}>  $items
     * @return int number of totals corrected
     */
    public function fix(int $ownerId, array $items): int
    {
        // Purchase first: the sale debt split reads the purchase total.
        usort($items, fn ($a, $b) => ($a['kind'] === 'purchase' ? 0 : 1) <=> ($b['kind'] === 'purchase' ? 0 : 1));

        $fixed = 0;
        foreach ($items as $item) {
            $fixed += DB::transaction(function () use ($ownerId, $item) {
                // Re-read under lock and recompute, so a second click changes nothing.
                $car = Car::where('owner_id', $ownerId)->lockForUpdate()->find($item['id']);
                $row = $car ? $this->mismatch($car, $item['kind']) : null;
                if (! $row || ! $row['fixable']) {
                    return 0;
                }

                $item['kind'] === 'sale'
                    ? $this->fixSale($car, $row['expected'])
                    : $this->fixPurchase($car, $row['expected']);

                return 1;
            });
        }

        return $fixed;
    }

    private function mismatch(Car $car, string $kind): ?array
    {
        $attributes = $car->getAttributes();
        $stored = (float) ($kind === 'sale' ? $car->total_s : $car->total);

        // total_s = 0 means the car has no sale pricing yet.
        if ($kind === 'sale' && $stored == 0) {
            return null;
        }

        $expected = $kind === 'sale' ? Car::salesTotal($attributes) : Car::purchaseTotal($attributes);
        if (abs($stored - $expected) < 1) {
            return null;
        }

        return [
            'id' => $car->id,
            'kind' => $kind,
            'lot' => $car->car_number,
            'vin' => $car->vin,
            'car_type' => $car->car_type,
            'client' => $car->client?->name,
            'stored' => $stored,
            'expected' => $expected,
            // A total with no price fields behind it (old/imported rows) is never zeroed automatically.
            'fixable' => $expected > 0,
        ];
    }

    private function fixPurchase(Car $car, float $total): void
    {
        $car->update([
            'total' => $total,
            'profit' => $this->carService->computeProfit((float) $car->total_s, $total),
        ]);
    }

    private function fixSale(Car $car, float $totalS): void
    {
        $old = (float) $car->total_s;
        $split = $this->carService->computeSaleDebtSplit($old, $totalS, (float) $car->total);

        if ((int) $car->client_id > 0) {
            app(AccountingController::class)->adjustCarSaleClientDebt(
                (float) $split['sales_delta'],
                (float) $split['cost_recovery_delta'],
                (float) $split['revenue_delta'],
                'تصحيح إجمالي السيارة '.$old.' ← '.$totalS.' '.$car->car_type.' '.$car->vin,
                (int) $car->client_id,
                $car->id,
                'App\Models\Car'
            );
        }

        $car->update([
            'total_s' => $totalS,
            'profit' => $this->carService->computeProfit($totalS, (float) $car->total),
            'results' => $this->carService->resolveResultsStatus(
                $totalS,
                (float) $car->paid,
                (float) $car->discount,
                (float) $car->damage_compensation
            ),
        ]);
    }
}
