<?php

namespace App\Services;

use App\Models\Participation;
use App\Models\Seller;
use App\Models\SellerSettlement;

class SellerLiquidationService
{
    /**
     * Deuda pendiente total por vendedor (suma de todos los sorteos).
     *
     * @return array<int, float>
     */
    public function getPendingLiquidationBySellers(array $sellerIds): array
    {
        if ($sellerIds === []) {
            return [];
        }

        $totalsBySellerLottery = $this->computeTotalsBySellerLottery($sellerIds);

        $paidBySellerLottery = SellerSettlement::query()
            ->whereIn('seller_id', $sellerIds)
            ->selectRaw('seller_id, lottery_id, SUM(paid_amount) as total_paid')
            ->groupBy('seller_id', 'lottery_id')
            ->get()
            ->keyBy(fn ($row) => $row->seller_id.':'.$row->lottery_id);

        $result = array_fill_keys($sellerIds, 0.0);

        foreach ($totalsBySellerLottery as $key => $totalToLiquidate) {
            [$sellerId] = array_map('intval', explode(':', $key, 2));
            $totalPaid = (float) ($paidBySellerLottery[$key]->total_paid ?? 0);
            $pending = $totalToLiquidate - $totalPaid;
            if ($pending > 0) {
                $result[$sellerId] = ($result[$sellerId] ?? 0) + $pending;
            }
        }

        return $result;
    }

    /**
     * Deuda pendiente de liquidación de vendedores de una entidad para un sorteo.
     */
    public function sumPendingLiquidationForEntityLottery(int $entityId, int $lotteryId): float
    {
        $sellerIds = Seller::query()
            ->whereHas('entities', fn ($q) => $q->where('entities.id', $entityId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($sellerIds === []) {
            return 0.0;
        }

        return array_sum($this->getPendingLiquidationBySellerLottery($sellerIds, $lotteryId));
    }

    /**
     * Desglose por vendedor previo a devolución/liquidación a administración:
     * importe pendiente y participaciones aún asignadas (no vendidas) que deben devolverse antes.
     *
     * @return list<array{seller_id: int, name: string, pending_amount: float, physical_in_hand: int, assigned_unsold: int, participations: list<array{id: int, code: string, set_label: string, is_digital: bool}>}>
     */
    public function pendingBreakdownForEntityLottery(int $entityId, int $lotteryId): array
    {
        $sellers = Seller::query()
            ->whereHas('entities', fn ($q) => $q->where('entities.id', $entityId))
            ->with('user:id,name,last_name,last_name2')
            ->get();
        if ($sellers->isEmpty()) {
            return [];
        }

        $sellerIds = $sellers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pendingBySeller = $this->getPendingLiquidationBySellerLottery($sellerIds, $lotteryId);

        $assignedBase = Participation::query()
            ->whereIn('seller_id', $sellerIds)
            ->where('status', 'asignada')
            ->whereHas('set', fn ($q) => $q->where('entity_id', $entityId)
                ->whereHas('reserve', fn ($r) => $r->where('lottery_id', $lotteryId)));

        $assignedBySeller = (clone $assignedBase)
            ->selectRaw('seller_id, COUNT(*) as total')
            ->groupBy('seller_id')
            ->pluck('total', 'seller_id');

        $physicalBySeller = (clone $assignedBase)
            ->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')")
            ->selectRaw('seller_id, COUNT(*) as total')
            ->groupBy('seller_id')
            ->pluck('total', 'seller_id');

        $assignedParticipations = (clone $assignedBase)
            ->with(['set:id,set_number'])
            ->orderBy('seller_id')
            ->orderBy('id')
            ->limit(300)
            ->get(['id', 'seller_id', 'set_id', 'participation_code']);

        $participationsBySeller = [];
        foreach ($assignedParticipations as $participation) {
            $sid = (int) $participation->seller_id;
            $code = (string) ($participation->participation_code ?? '');
            $setNumber = $participation->set?->set_number;
            $participationsBySeller[$sid][] = [
                'id' => (int) $participation->id,
                'code' => $code !== '' ? $code : ('#'.$participation->id),
                'set_label' => $setNumber !== null ? ('Set '.$setNumber) : ('Set #'.(int) $participation->set_id),
                'is_digital' => str_starts_with($code, '1D/'),
            ];
        }

        $rows = [];
        foreach ($sellers as $seller) {
            $pending = round((float) ($pendingBySeller[$seller->id] ?? 0), 2);
            $assigned = (int) ($assignedBySeller[$seller->id] ?? 0);
            $physical = (int) ($physicalBySeller[$seller->id] ?? 0);
            if ($pending <= 0 && $assigned <= 0) {
                continue;
            }
            $name = trim(implode(' ', array_filter([$seller->name, $seller->last_name, $seller->last_name2])));
            if ($name === '' && $seller->user) {
                $name = trim(implode(' ', array_filter([$seller->user->name, $seller->user->last_name, $seller->user->last_name2])));
            }
            $rows[] = [
                'seller_id' => (int) $seller->id,
                'name' => $name !== '' ? $name : ('Vendedor #'.$seller->id),
                'pending_amount' => $pending,
                'physical_in_hand' => $physical,
                'assigned_unsold' => $assigned,
                'participations' => $participationsBySeller[(int) $seller->id] ?? [],
            ];
        }

        usort($rows, fn ($a, $b) => [$b['assigned_unsold'], $b['pending_amount']] <=> [$a['assigned_unsold'], $a['pending_amount']]);

        return $rows;
    }

    public function hasPendingSellerLiquidationForEntityLottery(int $entityId, int $lotteryId): bool
    {
        return $this->sumPendingLiquidationForEntityLottery($entityId, $lotteryId) > 0;
    }

    /**
     * @return array<int, float> seller_id => importe pendiente del sorteo
     */
    public function getPendingLiquidationBySellerLottery(array $sellerIds, int $lotteryId, ?array $reserveIds = null): array
    {
        if ($sellerIds === []) {
            return [];
        }

        $totalsBySellerLottery = $this->computeTotalsBySellerLottery($sellerIds, $lotteryId, $reserveIds);

        $paidQuery = SellerSettlement::query()
            ->whereIn('seller_id', $sellerIds)
            ->where('lottery_id', $lotteryId);

        if ($reserveIds !== null && $reserveIds !== []) {
            $paidQuery->where(function ($q) use ($reserveIds) {
                $q->whereIn('reserve_id', $reserveIds)->orWhereNull('reserve_id');
            });
        }

        $paidBySellerLottery = $paidQuery
            ->selectRaw('seller_id, lottery_id, SUM(paid_amount) as total_paid')
            ->groupBy('seller_id', 'lottery_id')
            ->get()
            ->keyBy(fn ($row) => $row->seller_id.':'.$row->lottery_id);

        $result = array_fill_keys($sellerIds, 0.0);

        foreach ($totalsBySellerLottery as $key => $totalToLiquidate) {
            [$sellerId] = array_map('intval', explode(':', $key, 2));
            $totalPaid = (float) ($paidBySellerLottery[$key]->total_paid ?? 0);
            $pending = $totalToLiquidate - $totalPaid;
            if ($pending > 0) {
                $result[$sellerId] = ($result[$sellerId] ?? 0) + $pending;
            }
        }

        return $result;
    }

    /**
     * @return array<string, float> clave "sellerId:lotteryId" => importe a liquidar
     */
    private function computeTotalsBySellerLottery(array $sellerIds, ?int $lotteryId = null, ?array $reserveIds = null): array
    {
        $totalsBySellerLottery = [];

        foreach ($sellerIds as $sellerId) {
            $participations = $this->settlementEligibleParticipationsQuery((int) $sellerId, $lotteryId, $reserveIds)
                ->with(['set.reserve', 'pendingDigitalSales'])
                ->get();

            foreach ($participations as $participation) {
                $participationLotteryId = (int) ($participation->set->reserve->lottery_id ?? 0);
                if ($participationLotteryId <= 0) {
                    continue;
                }

                if ($lotteryId !== null && $participationLotteryId !== $lotteryId) {
                    continue;
                }

                $key = $sellerId.':'.$participationLotteryId;
                $totalsBySellerLottery[$key] = ($totalsBySellerLottery[$key] ?? 0)
                    + (float) ($participation->set->total_participation_amount ?? 0);
            }
        }

        return $totalsBySellerLottery;
    }

    private function settlementEligibleParticipationsQuery(int $sellerId, ?int $lotteryId = null, ?array $reserveIds = null)
    {
        $query = Participation::query()
            ->eligibleForSellerSettlement($sellerId)
            ->with('set');

        if ($lotteryId) {
            $query->whereHas('set.reserve', fn ($q) => $q->where('lottery_id', $lotteryId));
        }
        if ($reserveIds !== null && $reserveIds !== []) {
            $query->whereHas('set', fn ($q) => $q->whereIn('reserve_id', $reserveIds));
        }

        return $query;
    }
}
