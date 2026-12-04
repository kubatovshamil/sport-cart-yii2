<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Catalog\LegalEntity;

final class PaymentSplitter
{
    /**
     * Splits goods by seller and distributes delivery proportionally.
     *
     * The largest-remainder method keeps the sum of payments exactly equal
     * to the order total in whole rubles.
     *
     * @param list<LineResult> $lines
     * @param array<string, LegalEntity> $legalEntities
     * @return list<Payment>
     */
    public function split(array $lines, int $deliveryCost, array $legalEntities): array
    {
        $goodsTotals = [];

        foreach ($lines as $line) {
            $goodsTotals[$line->sellerId] = ($goodsTotals[$line->sellerId] ?? 0) + $line->total;
        }

        if ($goodsTotals === []) {
            return [];
        }

        $totalGoods = array_sum($goodsTotals);
        $deliveryShares = $totalGoods > 0
            ? $this->allocate($deliveryCost, $goodsTotals, $totalGoods)
            : $this->assignToFirstSeller($deliveryCost, $goodsTotals);

        $payments = [];

        foreach ($legalEntities as $id => $entity) {
            $goods = $goodsTotals[$id] ?? 0;
            $delivery = $deliveryShares[$id] ?? 0;

            if ($goods === 0 && $delivery === 0) {
                continue;
            }

            $payments[] = new Payment(
                legalEntityId: $id,
                legalEntityName: $entity->name,
                goodsTotal: $goods,
                delivery: $delivery,
                amount: $goods + $delivery,
            );
        }

        return $payments;
    }

    /**
     * @param array<string, int> $weights
     * @return array<string, int>
     */
    private function allocate(int $amount, array $weights, int $totalWeight): array
    {
        $shares = [];
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $id => $weight) {
            $numerator = $amount * $weight;
            $share = intdiv($numerator, $totalWeight);

            $shares[$id] = $share;
            $remainders[$id] = $numerator % $totalWeight;
            $allocated += $share;
        }

        $remaining = $amount - $allocated;

        if ($remaining > 0) {
            $ids = array_keys($weights);

            usort($ids, static function (string $a, string $b) use ($remainders): int {
                return ($remainders[$b] <=> $remainders[$a]) ?: strcmp($a, $b);
            });

            foreach (array_slice($ids, 0, $remaining) as $id) {
                $shares[$id]++;
            }
        }

        return $shares;
    }

    /**
     * @param array<string, int> $goodsTotals
     * @return array<string, int>
     */
    private function assignToFirstSeller(int $deliveryCost, array $goodsTotals): array
    {
        $shares = array_fill_keys(array_keys($goodsTotals), 0);
        $firstSeller = array_key_first($goodsTotals);

        if ($firstSeller !== null) {
            $shares[$firstSeller] = $deliveryCost;
        }

        return $shares;
    }
}
