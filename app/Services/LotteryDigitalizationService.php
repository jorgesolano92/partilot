<?php

namespace App\Services;

use App\Models\Lottery;
use App\Models\Participation;

class LotteryDigitalizationService
{
    public function __construct(
        private readonly LotteryDrawDateGuardService $drawDateGuard,
    ) {
    }

    public const IRREVERSIBLE_NOTICE = 'El proceso de digitalización no se puede deshacer. Si la participación tiene premio, el cobro será online.';

    public const STORAGE_NOTICE = 'Guardar en almacén no digitaliza la participación. Solo podrás consultar el resultado; el cobro presencial requiere acudir a la entidad con el papel.';

    public const STORAGE_WALLET_MESSAGE = 'Esta participación solo se podrá cobrar de manera presencial, ya que no está digitalizada. Lo que ves aquí es una extensión informativa de tu participación.';

    /** Sorteo completado o cancelado (cuando las reglas de fecha están activas). */
    private const CLOSED_STATUSES = [3, 4];

    private const CANCELLED_STATUS = 4;

    public function isDigitalizationClosed(Lottery $lottery): bool
    {
        if ((int) $lottery->status === self::CANCELLED_STATUS) {
            return true;
        }

        // Modo depuración: LOTTERY_ENFORCE_DRAW_DATE_RULES=false omite plazos y sorteos ya celebrados.
        if (! $this->drawDateGuard->isEnforcementEnabled()) {
            return false;
        }

        if (in_array((int) $lottery->status, self::CLOSED_STATUSES, true)) {
            return true;
        }

        if ($lottery->digitalization_closed_at && now()->gte($lottery->digitalization_closed_at)) {
            return true;
        }

        if ($lottery->deadline_date && now()->startOfDay()->gt($lottery->deadline_date)) {
            return true;
        }

        return false;
    }

    public function digitalizationClosedMessage(Lottery $lottery): string
    {
        return 'El plazo de digitalización para el sorteo «'.($lottery->name ?? '—').'» ha finalizado.';
    }

    public function assertCanRegisterInWallet(Lottery $lottery): void
    {
        if ($this->isDigitalizationClosed($lottery)) {
            throw new \InvalidArgumentException($this->digitalizationClosedMessage($lottery));
        }
    }

    public function isPhysicalParticipation(Participation $participation): bool
    {
        $code = (string) ($participation->participation_code ?? '');
        if (str_starts_with($code, '1D/')) {
            return false;
        }

        $participation->loadMissing('set');
        $set = $participation->set;
        if (! $set) {
            return false;
        }

        $physical = (int) ($set->physical_participations ?? 0);
        $digital = (int) ($set->digital_participations ?? 0);

        return $physical > 0 || ($physical <= 0 && $digital <= 0);
    }

    /**
     * @return array{
     *   can_digitalize: bool,
     *   can_store_in_warehouse: bool,
     *   can_manage: bool,
     *   digitalization_closed: bool,
     *   notice: ?string
     * }
     */
    public function walletRegistrationOptions(Participation $participation, ?Lottery $lottery, bool $hasWon = false, ?string $drawStatus = null): array
    {
        if (! $lottery) {
            return [
                'can_digitalize' => false,
                'can_store_in_warehouse' => false,
                'can_manage' => false,
                'digitalization_closed' => false,
                'notice' => null,
            ];
        }

        $closed = $this->isDigitalizationClosed($lottery);
        $physical = $this->isPhysicalParticipation($participation);
        $sorteado = $drawStatus === 'completed';

        // Tras el sorteo no se «digitaliza»; se gestiona (cobrar/donar/código) si hay premio y no es pago presencial/mayor.
        $canDigitalize = $physical && ! $closed && ! $sorteado;
        $canStore = $physical && ! $closed && ! $sorteado;
        $canManage = $physical && $sorteado && $hasWon;
        $notice = $closed && ! $canManage
            ? $this->digitalizationClosedMessage($lottery)
            : null;

        if ($canManage) {
            $gate = app(EntityLotteryPrizePaymentService::class)->evaluateOnlineCollection($participation);
            if (in_array($gate['block_reason'] ?? null, ['mode_presencial', 'high_decimo_prize', 'unilateral_block'], true)) {
                $canManage = false;
                $notice = $gate['user_message'] ?? $notice;
            }
        }

        return [
            'can_digitalize' => $canDigitalize,
            'can_store_in_warehouse' => $canStore,
            'can_manage' => $canManage,
            'digitalization_closed' => $closed,
            'notice' => $notice,
        ];
    }
}
