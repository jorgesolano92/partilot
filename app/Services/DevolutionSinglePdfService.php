<?php

namespace App\Services;

use App\Models\DesignFormat;
use App\Models\Devolution;
use App\Models\Participation;
use App\Models\ParticipationActivityLog;
use App\Models\Set;
use Carbon\Carbon;

class DevolutionSinglePdfService
{
    public function __construct(
        private readonly ContractDocumentService $documents
    ) {}

    /**
     * @return array{binary: string, filename: string, devolution: Devolution}
     */
    public function build(int $devolutionId): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(120);

        $devolution = Devolution::with([
            'entity.managers.user',
            'lottery',
            'reserve',
            'seller',
            'user',
            'details.participation.set',
        ])->find($devolutionId);

        if (! $devolution) {
            throw new \InvalidArgumentException('Devolución no encontrada.');
        }

        $details = $devolution->details;
        $byAction = $details->groupBy(fn ($d) => (string) $d->action);

        $reserveId = $devolution->resolvedReserveId();
        $reservationNumbers = '';
        if ($devolution->reserve) {
            $nums = $devolution->reserve->reservation_numbers;
            $reservationNumbers = is_array($nums)
                ? implode(' · ', array_values(array_filter($nums, fn ($n) => trim((string) $n) !== '')))
                : (string) ($nums ?? $devolution->reserve->id);
        }

        $code = 'DEV-'.str_pad((string) $devolution->id, 4, '0', STR_PAD_LEFT);
        $firstSet = null;
        $totalPlayed = 0.0;
        $totalDonation = 0.0;

        // Mapa de códigos de seguridad de 21 dígitos por set_id + participation_number
        $setIdsInDetails = $details->map(fn ($d) => $d->participation?->set_id)->filter()->unique()->values()->all();
        $ticketRefBySet = [];
        if (! empty($setIdsInDetails)) {
            $setsForRef = Set::whereIn('id', $setIdsInDetails)->get(['id', 'tickets']);
            foreach ($setsForRef as $s) {
                if (is_array($s->tickets)) {
                    foreach ($s->tickets as $t) {
                        if (isset($t['n'], $t['r'])) {
                            $ticketRefBySet[$s->id][(int) $t['n']] = (string) $t['r'];
                        }
                    }
                }
            }
        }

        // Consultar estado previo si existe en ParticipationActivityLog para este movimiento
        $prevStatusByParticipationId = [];
        $partIds = $details->pluck('participation_id')->filter()->values()->all();
        if (! empty($partIds)) {
            $logs = ParticipationActivityLog::query()
                ->whereIn('participation_id', $partIds)
                ->whereNotNull('old_status')
                ->orderByDesc('id')
                ->get(['participation_id', 'old_status', 'activity_type']);
            foreach ($logs as $log) {
                $pid = (int) $log->participation_id;
                if (! isset($prevStatusByParticipationId[$pid])) {
                    $prevStatusByParticipationId[$pid] = (string) $log->old_status;
                }
            }
        }

        $normalRows = [];
        $annulledRows = [];

        foreach ($details as $detail) {
            $p = $detail->participation;
            $set = $p?->set;
            if (! $firstSet && $set) {
                $firstSet = $set;
            }
            $played = round((float) ($set?->played_amount ?? 0), 2);
            $donation = round((float) ($set?->donation_amount ?? 0), 2);
            $totalPlayed += $played;
            $totalDonation += $donation;

            $action = (string) $detail->action;
            $actionText = $this->actionLabel($action);
            $numInt = $p?->participation_number !== null ? (int) $p->participation_number : null;
            $visibleControl = $p?->display_participation_code ?: ($p?->participation_code ?: ('#'.($p->id ?? '')));
            $securityCode = ($set && $numInt !== null && isset($ticketRefBySet[$set->id][$numInt]))
                ? $ticketRefBySet[$set->id][$numInt]
                : '—';

            $rawOld = $p ? ($prevStatusByParticipationId[(int) $p->id] ?? null) : null;
            $originStatus = $this->originStatusLabel($action, $rawOld, $devolution->seller_id !== null || ($p?->seller_id !== null));

            $rowItem = [
                'control_visible' => $visibleControl,
                'security_code' => $securityCode,
                'numbers' => $reservationNumbers !== '' ? $reservationNumbers : '—',
                'origin_status' => $originStatus,
                'action' => $actionText,
            ];

            if ($action === 'anular') {
                $annulledRows[] = $rowItem;
            } else {
                $normalRows[] = $rowItem;
            }
        }

        // Añadir anuladas vinculadas al mismo bloque/reserva al final con numeración diferente
        $reserveSetIds = $reserveId
            ? Set::where('reserve_id', $reserveId)->pluck('id')->all()
            : ($firstSet ? [$firstSet->id] : []);

        $rows = [];
        $seq = 1;
        foreach ($normalRows as $r) {
            $r['mov'] = (string) $seq++;
            $r['is_annulled'] = false;
            $rows[] = $r;
        }
        $annulSeq = 1;
        foreach ($annulledRows as $r) {
            $r['mov'] = 'ANUL-'.$annulSeq++;
            $r['is_annulled'] = true;
            $rows[] = $r;
        }

        $totalDetailRows = count($rows);
        $maxPdfRows = 250;
        $truncatedPdfRows = false;
        if ($totalDetailRows > $maxPdfRows) {
            $truncatedPdfRows = true;
            // El tope incluye anuladas. Si se dejan todas, DomPDF pasa el tiempo de Apache (504).
            $annulledTail = array_values(array_filter($rows, fn ($r) => ! empty($r['is_annulled'])));
            $normalHead = array_values(array_filter($rows, fn ($r) => empty($r['is_annulled'])));
            $annulledTail = array_slice($annulledTail, 0, $maxPdfRows);
            $normalHead = array_slice($normalHead, 0, max(0, $maxPdfRows - count($annulledTail)));
            $rows = array_merge($normalHead, $annulledTail);
        }
        $primaryManager = $devolution->entity?->managers?->sortByDesc('is_primary')->first()?->user;
        $responsibleName = $primaryManager
            ? trim(implode(' ', array_filter([$primaryManager->name, $primaryManager->last_name, $primaryManager->last_name2])))
            : '—';
        $responsibleDni = $primaryManager?->dni ?: ($primaryManager?->nif_cif ?: '—');
        $entityCif = $devolution->entity?->nif_cif ?: '—';

        $reserveCounts = [
            'has_digitales' => false,
            'hechas_total' => 0,
            'fisicas_hechas' => 0,
            'digitales_hechas' => 0,
            'vendidas_total' => 0,
            'fisicas_vendidas' => 0,
            'digitales_vendidas' => 0,
            'devueltas_total' => 0,
            'fisicas_devueltas' => 0,
            'digitales_devueltas' => 0,
            'disponibles' => 0,
            'anuladas' => 0,
        ];
        if (! empty($reserveSetIds)) {
            $base = Participation::whereIn('set_id', $reserveSetIds);
            $physicalBase = (clone $base)->whereRaw("(participation_code IS NULL OR participation_code NOT LIKE '1D/%')");
            $digitalBase = (clone $base)->whereRaw("participation_code LIKE '1D/%'");

            $reserveCounts['fisicas_hechas'] = (clone $physicalBase)->count();
            $reserveCounts['digitales_hechas'] = (clone $digitalBase)->count();
            $reserveCounts['hechas_total'] = $reserveCounts['fisicas_hechas'] + $reserveCounts['digitales_hechas'];
            $reserveCounts['has_digitales'] = $reserveCounts['digitales_hechas'] > 0;

            $reserveCounts['fisicas_vendidas'] = (clone $physicalBase)->sold()->count();
            $reserveCounts['digitales_vendidas'] = (clone $digitalBase)->sold()->count();
            $reserveCounts['vendidas_total'] = $reserveCounts['fisicas_vendidas'] + $reserveCounts['digitales_vendidas'];

            $reserveCounts['fisicas_devueltas'] = (clone $physicalBase)->where('status', 'devuelta')->count();
            $reserveCounts['digitales_devueltas'] = (clone $digitalBase)->where('status', 'devuelta')->count();
            $reserveCounts['devueltas_total'] = $reserveCounts['fisicas_devueltas'] + $reserveCounts['digitales_devueltas'];

            $reserveCounts['disponibles'] = (clone $base)->whereNotIn('status', ['vendida', 'pagada', 'devuelta', 'anulada'])->count();
            $reserveCounts['anuladas'] = (clone $base)->where('status', 'anulada')->count();

            // Importes sobre participaciones VENDIDAS de la reserva
            $soldBySet = Participation::whereIn('set_id', $reserveSetIds)
                ->sold()
                ->selectRaw('set_id, COUNT(*) as c')
                ->groupBy('set_id')
                ->pluck('c', 'set_id');
            $setsInfo = Set::with('reserve:id,reservation_numbers')
                ->whereIn('id', $reserveSetIds)
                ->get(['id', 'reserve_id', 'played_amount', 'donation_amount', 'total_participation_amount']);
            $soldPlayedTotal = 0.0;
            $soldDonationTotal = 0.0;
            foreach ($setsInfo as $st) {
                $cnt = (int) ($soldBySet[$st->id] ?? 0);
                if ($cnt > 0) {
                    $soldPlayedTotal += $cnt * $st->administrationLiquidationUnitPrice();
                    $soldDonationTotal += $cnt * round((float) ($st->donation_amount ?? 0), 2);
                }
            }
            $totalPlayed = $soldPlayedTotal;
            $totalDonation = $soldDonationTotal;
        }
        $ticketPrice = (float) ($devolution->lottery?->ticket_price ?? 20.0);
        if ($ticketPrice <= 0) {
            $ticketPrice = 20.0;
        }
        $lotteryAmount = 0.0;
        if (! empty($reserveSetIds) && isset($setsInfo) && isset($soldBySet)) {
            $byNumberPdf = [];
            foreach ($setsInfo as $st) {
                $cnt = (int) ($soldBySet[$st->id] ?? 0);
                if ($cnt <= 0) {
                    continue;
                }
                $amtSet = $cnt * $st->administrationLiquidationUnitPrice();
                $rawNums = is_array($st->reserve?->reservation_numbers) ? $st->reserve->reservation_numbers : [];
                $nums = array_values(array_filter(array_map(fn ($n) => trim((string) $n), $rawNums), fn ($n) => $n !== ''));
                if ($nums === []) {
                    $nums = ['_unico_'];
                }
                $perNum = $amtSet / count($nums);
                foreach ($nums as $n) {
                    $byNumberPdf[$n] = ($byNumberPdf[$n] ?? 0.0) + $perNum;
                }
            }
            foreach ($byNumberPdf as $amtNum) {
                $amtNum = round($amtNum, 4);
                if ($amtNum > 0.009) {
                    $lotteryAmount += round(ceil(($amtNum - 0.0001) / $ticketPrice) * $ticketPrice, 2);
                }
            }
            $lotteryAmount = round($lotteryAmount, 2);
        } else {
            $lotteryAmount = $totalPlayed > 0.009
                ? round(ceil($totalPlayed / $ticketPrice) * $ticketPrice, 2)
                : 0.0;
        }
        if ($reserveCounts['devueltas_total'] === 0) {
            $fallbackDev = ($byAction->get('devolver')?->count() ?? 0)
                + ($byAction->get('devolver_vendedor')?->count() ?? 0);
            $reserveCounts['fisicas_devueltas'] = $fallbackDev;
            $reserveCounts['devueltas_total'] = $fallbackDev;
        }

        $designImageDataUri = $this->resolveDesignDataUri($reserveSetIds);
        $logoDataUri = $this->fileToDataUri(public_path('logo.svg'), 'image/svg+xml')
            ?: $this->fileToDataUri(public_path('logo_menu.svg'), 'image/svg+xml');
        $qrDataUri = null;
        try {
            $qrPayload = \Illuminate\Support\Facades\URL::signedRoute('devolutions.qr.devolution', ['id' => $devolution->id]);
            $qrDataUri = $this->buildQrDataUri($qrPayload);
        } catch (\Throwable) {
            $qrDataUri = null;
        }

        $icons = $this->buildIcons();

        $isSellerDevolution = $devolution->seller_id !== null;
        $isOfflineSeller = $isSellerDevolution && $devolution->seller?->seller_type === 'externo';
        $isOnlineSeller = $isSellerDevolution && ! $isOfflineSeller;
        $sellerName = $devolution->seller
            ? trim(implode(' ', array_filter([$devolution->seller->name, $devolution->seller->last_name, $devolution->seller->last_name2])))
            : '—';
        $sellerDni = $devolution->seller?->dni ?: ($devolution->seller?->nif_cif ?: '—');

        $sellerSignatureDataUri = null;
        if (! empty($devolution->seller_signature_path)) {
            $sigPath = storage_path('app/public/'.ltrim((string) $devolution->seller_signature_path, '/'));
            $sellerSignatureDataUri = $this->fileToDataUri($sigPath, 'image/png');
        }
        $managerSignatureDataUri = null;
        if (! empty($devolution->manager_signature_path)) {
            $mSigPath = storage_path('app/public/'.ltrim((string) $devolution->manager_signature_path, '/'));
            $managerSignatureDataUri = $this->fileToDataUri($mSigPath, 'image/png');
        }

        $binary = $this->documents->renderPdfBinary('devolutions.single_pdf', [
            'devolution' => $devolution,
            'code' => $code,
            'typeLabel' => $devolution->typeLabel(),
            'isAnnulment' => $devolution->isAnnulment(),
            'isOfflineSeller' => $isOfflineSeller,
            'isOnlineSeller' => $isOnlineSeller,
            'sellerName' => $sellerName !== '' ? $sellerName : '—',
            'sellerDni' => $sellerDni,
            'sellerSignatureDataUri' => $sellerSignatureDataUri,
            'managerSignatureDataUri' => $managerSignatureDataUri,
            'sellerSignedAtLabel' => $devolution->seller_signed_at ? $devolution->seller_signed_at->format('d/m/Y H:i') : null,
            'managerSignedAtLabel' => $devolution->manager_signed_at ? $devolution->manager_signed_at->format('d/m/Y H:i') : null,
            'sellerAcceptedAtLabel' => $devolution->seller_accepted_at ? $devolution->seller_accepted_at->format('d/m/Y H:i') : null,
            'dateLabel' => Carbon::parse($devolution->devolution_date)->format('d/m/Y'),
            'timeLabel' => Carbon::now()->format('H:i'),
            'generatedAt' => Carbon::now()->format('d/m/Y H:i'),
            'reserveId' => $reserveId,
            'reservationNumbers' => $reservationNumbers !== '' ? $reservationNumbers : '—',
            'responsibleName' => $responsibleName !== '' ? $responsibleName : '—',
            'responsibleDni' => $responsibleDni,
            'entityCif' => $entityCif,
            'reserveCounts' => $reserveCounts,
            'unitPlayed' => round((float) ($firstSet?->played_amount ?? 0), 2),
            'unitDonation' => round((float) ($firstSet?->donation_amount ?? 0), 2),
            'totalPlayed' => round($totalPlayed, 2),
            'totalDonation' => round($totalDonation, 2),
            'lotteryAmount' => $lotteryAmount,
            'serieLabel' => $firstSet?->set_name ?: ($firstSet ? 'Set #'.$firstSet->set_number : '—'),
            'designImageDataUri' => $designImageDataUri,
            'logoDataUri' => $logoDataUri,
            'qrDataUri' => $qrDataUri,
            'icons' => $icons,
            'rows' => $rows,
            'totalDetailRows' => $totalDetailRows,
            'truncatedPdfRows' => $truncatedPdfRows,
            'counts' => [
                'devolver' => ($byAction->get('devolver')?->count() ?? 0)
                    + ($byAction->get('devolver_vendedor')?->count() ?? 0),
                'vender' => $byAction->get('vender')?->count() ?? 0,
                'anular' => $byAction->get('anular')?->count() ?? 0,
                'total' => $details->count(),
            ],
            'liquidation' => $devolution->isAnnulment()
                ? null
                : (float) ($devolution->total_liquidation ?? 0),
        ]);

        $filename = 'devolucion-'.$devolution->id.'-'.Carbon::now()->format('Ymd').'.pdf';

        return [
            'binary' => $binary,
            'filename' => $filename,
            'devolution' => $devolution,
        ];
    }

    public function buildQrDataUri(string $payload): ?string
    {
        try {
            $svg = (string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(64)->margin(0)->generate($payload);
            if ($svg !== '') {
                return 'data:image/svg+xml;base64,'.base64_encode($svg);
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Iconos SVG codificados en base64 para que DomPDF los renderice dentro de <img>.
     *
     * @return array<string, string>
     */
    public function buildIcons(): array
    {
        $wrap = fn (string $inner, string $stroke = '#1e293b') => 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="'.$stroke.'" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">'.$inner.'</svg>'
        );

        return [
            'building' => $wrap('<path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01"/><path d="M9 12v.01"/><path d="M9 15v.01"/>'),
            'layers' => $wrap('<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>'),
            'ticket' => $wrap('<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>'),
            'cart' => $wrap('<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>'),
            'return' => $wrap('<polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/>', '#d97706'),
            'cancel' => $wrap('<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>'),
            'coins' => $wrap('<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/><path d="M4 11v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6"/>'),
            'dice' => $wrap('<rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1"/><circle cx="15.5" cy="8.5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="8.5" cy="15.5" r="1"/><circle cx="15.5" cy="15.5" r="1"/>'),
            'heart' => $wrap('<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>'),
            'bookmark' => $wrap('<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>'),
            'grid' => $wrap('<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>'),
            'info' => $wrap('<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>', '#475569'),
            'shield' => $wrap('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>', '#16a34a'),
            'award' => $wrap('<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>', '#b45309'),
        ];
    }

    private function originStatusLabel(string $action, ?string $rawOld, bool $fromSeller): string
    {
        if ($rawOld !== null && $rawOld !== '') {
            return match ($rawOld) {
                'asignada' => 'Disponible DV',
                'disponible_dv' => 'Disponible DV',
                'disponible' => 'Disponible',
                'vendida', 'pagada' => 'Vendida',
                'devuelta' => 'Devuelta',
                'anulada' => 'Anulada',
                default => ucfirst($rawOld),
            };
        }

        if ($action === 'devolver_vendedor' || $fromSeller) {
            return 'Disponible DV';
        }

        return 'Disponible';
    }

    /**
     * @param  array<int>  $setIds
     */
    public function resolveDesignDataUri(array $setIds): ?string
    {
        if (empty($setIds)) {
            return null;
        }
        $dfs = DesignFormat::whereIn('set_id', $setIds)
            ->whereNotNull('snapshot_path')
            ->get(['snapshot_path']);

        foreach ($dfs as $df) {
            $rel = ltrim((string) $df->snapshot_path, '/');
            if ($rel === '') {
                continue;
            }
            $candidates = [
                public_path('uploads/'.$rel),
                public_path('storage/'.$rel),
                storage_path('app/public/'.$rel),
                public_path($rel),
            ];
            foreach ($candidates as $path) {
                if (is_file($path)) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'jpg', 'jpeg' => 'image/jpeg',
                        'svg' => 'image/svg+xml',
                        'webp' => 'image/webp',
                        default => 'image/png',
                    };

                    return $this->fileToDataUri($path, $mime);
                }
            }
        }

        return null;
    }

    public function fileToDataUri(string $path, string $mime): ?string
    {
        if (! is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($raw);
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'devolver', 'devolver_vendedor' => 'Devuelta',
            'vender' => 'Vendida',
            'anular' => 'Anulada',
            default => $action,
        };
    }
}
