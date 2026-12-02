<?php

namespace App\Services;

use App\Mail\AdministrationContractMail;
use App\Mail\AdministrationContractSignedMail;
use App\Models\Administration;
use App\Models\LegalAcceptance;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AdministrationContractService
{
    public const VERSION = 'saas_v3';

    public const VERSION_LABEL = '3.0';

    public function __construct(
        private readonly ContractDocumentService $documents,
        private readonly LegalAcceptanceService $legalAcceptance,
    ) {}

    public function generateReference(Administration $administration): string
    {
        return sprintf('ADM-%s-%05d', now()->format('Y'), (int) $administration->id);
    }

    /**
     * @return bool true si el correo del contrato se envió correctamente
     */
    public function initializeForNewAdministration(Administration $administration): bool
    {
        $administration->update([
            'contract_status' => Administration::CONTRACT_PENDING,
            'contract_reference' => $this->generateReference($administration),
            'contract_version' => self::VERSION,
        ]);

        try {
            $this->sendContractInvitation($administration->fresh(['manager.user']));

            return true;
        } catch (\Throwable $e) {
            \Log::warning('No se pudo enviar contrato SaaS al crear administración '.$administration->id.': '.$e->getMessage());

            return false;
        }
    }

    public function sendContractInvitation(Administration $administration, ?int $userId = null): Administration
    {
        if ($administration->contract_status === Administration::CONTRACT_SIGNED) {
            throw new \InvalidArgumentException('El contrato ya está firmado.');
        }

        $recipientEmail = trim((string) $administration->email);
        if ($recipientEmail === '') {
            throw new \InvalidArgumentException('La administración no tiene email de contacto configurado.');
        }

        if (! $administration->contract_reference) {
            $administration->contract_reference = $this->generateReference($administration);
        }

        $token = Str::random(64);
        $administration->update([
            'contract_status' => Administration::CONTRACT_PENDING,
            'contract_token' => $token,
            'contract_sent_at' => now(),
            'contract_version' => self::VERSION,
        ]);

        try {
            Mail::to($recipientEmail)->send(
                new AdministrationContractMail($administration->fresh(['manager.user']), $token)
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando contrato SaaS administración: '.$e->getMessage());
            throw new \RuntimeException('No se pudo enviar el email del contrato.');
        }

        return $administration->fresh();
    }

    public function signContractByToken(
        string $token,
        string $signerName,
        string $signerNif,
        ?int $userId = null,
        ?string $ip = null,
        ?Request $request = null
    ): Administration {
        $administration = Administration::query()
            ->where('contract_token', $token)
            ->with(['manager.user'])
            ->first();

        if (! $administration || $administration->contract_status !== Administration::CONTRACT_PENDING) {
            throw new \InvalidArgumentException('El enlace de firma no es válido o el contrato ya fue gestionado.');
        }

        $signedAt = now();
        $signature = [
            'signer_name' => $signerName,
            'signer_nif' => $signerNif,
            'signed_at' => $signedAt,
            'signer_ip' => $ip ?? $request?->ip(),
        ];

        $pdfBinary = $this->documents->renderPdfBinary(
            'contracts.administration_saas_pdf',
            $this->buildViewData($administration, $signature)
        );

        $pdfPath = $this->documents->storeBinary(
            'contracts/administrations/'.$administration->id.'/saas-'.$signedAt->format('YmdHis').'.pdf',
            $pdfBinary
        );

        $updateData = [
            'contract_status' => Administration::CONTRACT_SIGNED,
            'contract_signed_at' => $signedAt,
            'contract_token' => null,
            'contract_signed_by_user_id' => $userId,
            'contract_signer_name' => $signerName,
            'contract_signer_nif' => $signerNif,
            'contract_pdf_path' => $pdfPath,
        ];

        // Si la administración estaba pendiente tras el alta, activarla automáticamente al firmar el contrato.
        if ($administration->status === null || (int) $administration->status === -1) {
            $updateData['status'] = Administration::STATUS_ACTIVE;
        }

        $administration->update($updateData);

        $administration = $administration->fresh(['manager.user']);
        $textHash = $this->textHash($administration);

        $signerUser = $userId ? User::query()->find($userId) : null;
        $this->legalAcceptance->record(
            action: LegalAcceptance::ACTION_CONTRATO_SAAS_ADMINISTRACION,
            user: $signerUser,
            version: self::VERSION,
            textHash: $textHash,
            administrationId: $administration->id,
            channel: LegalAcceptance::CHANNEL_WEB,
            request: $request,
            context: [
                'contract_reference' => $administration->contract_reference,
                'signer_name' => $signerName,
                'signer_nif' => $signerNif,
                'ip' => $ip,
                'via' => 'token',
            ],
        );

        try {
            Mail::to($administration->email)->send(
                new AdministrationContractSignedMail($administration, $pdfPath)
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando copia contrato SaaS firmado: '.$e->getMessage());
        }

        $this->sendPanelAccessCredentialsAutomatically($administration);

        return $administration;
    }

    /**
     * Envía automáticamente el correo con usuario fijo y enlace para establecer contraseña
     * cuando la administración firma el contrato SaaS.
     */
    private function sendPanelAccessCredentialsAutomatically(Administration $administration): void
    {
        $recipientEmail = trim((string) ($administration->email ?? ''));
        if ($recipientEmail === '' || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        /** @var User|null $panelUser */
        $panelUser = User::query()
            ->where('panel_account_type', 'administration')
            ->where('panel_account_id', $administration->id)
            ->first();

        if (! $panelUser) {
            return;
        }

        try {
            app(CommunicationEmailService::class)->sendAndLog(
                recipientEmail: $recipientEmail,
                recipientRole: 'gestor_administracion',
                recipientUser: $panelUser,
                messageType: 'administration_welcome',
                templateKey: null,
                mailClass: \App\Mail\AdministrationWelcomeMail::class,
                mailPayload: ['administration_id' => $administration->id, 'user_id' => $panelUser->id],
                context: ['administration_id' => $administration->id, 'source' => 'contract_signed'],
            );
        } catch (\Throwable $e) {
            \Log::warning('Fallo enviando credenciales automáticas tras firma de contrato: '.$e->getMessage());
        }
    }

    /**
     * @param  array{signer_name?: string, signer_nif?: string, signed_at?: \Illuminate\Support\Carbon, signer_ip?: string|null}  $signature
     * @return array<string, mixed>
     */
    public function buildViewData(Administration $administration, array $signature = []): array
    {
        $commercialName = trim((string) ($administration->name ?: $administration->society));
        $administration->loadMissing('manager.user');
        $manager = $administration->manager;

        // El firmante es una persona física: nunca precargar razón social ni CIF de la sociedad.
        $representativeName = trim((string) ($signature['signer_name'] ?? ''));
        if ($representativeName === '' && $manager) {
            $representativeName = $manager->resolvedContactFullName();
        }

        $representativeNif = trim((string) ($signature['signer_nif'] ?? ''));
        if ($representativeNif === '') {
            $candidates = [
                $manager ? (string) ($manager->contactField('nif_cif') ?? '') : '',
                (string) ($administration->nif_cif ?? ''),
            ];
            foreach ($candidates as $candidate) {
                $candidate = strtoupper(trim($candidate));
                if (self::isPersonalDocument($candidate)) {
                    $representativeNif = $candidate;
                    break;
                }
            }
        }

        $signedAt = $signature['signed_at'] ?? null;
        $signerName = trim((string) ($signature['signer_name'] ?? ''));
        $isSigned = $signerName !== '' && $signedAt !== null;

        $account = (string) ($administration->account ?? '');
        if ($account !== '' && ! str_starts_with($account, 'ES')) {
            $account = 'ES'.$account;
        }

        return [
            'administration' => $administration,
            'contractReference' => $administration->contract_reference ?: $this->generateReference($administration),
            'contractVersion' => self::VERSION_LABEL,
            'commercialName' => $commercialName !== '' ? $commercialName : '—',
            'society' => trim((string) $administration->society),
            'selaeCode' => trim((string) ($administration->admin_number ?? '')) ?: '—',
            'receivingCode' => trim((string) ($administration->receiving ?? '')) ?: '—',
            'nifCif' => trim((string) ($administration->nif_cif ?? '')) ?: '—',
            'address' => trim((string) ($administration->address ?? '')) ?: '—',
            'city' => trim((string) ($administration->city ?? '')) ?: '—',
            'province' => trim((string) ($administration->province ?? '')) ?: '—',
            'postalCode' => trim((string) ($administration->postal_code ?? '')) ?: '—',
            'email' => trim((string) ($administration->email ?? '')) ?: '—',
            'phone' => trim((string) ($administration->phone ?? '')) ?: '—',
            'iban' => $account !== '' ? $account : '—',
            'representativeName' => $representativeName !== '' ? $representativeName : '—',
            'representativeNif' => $representativeNif !== '' ? $representativeNif : '—',
            'paymentMode' => 'Pago puntual por TPV y domiciliación bancaria, configurable',
            'billingSwitchDefault' => 'Punto de Venta Autorizado / Entidad — configurable por Set',
            'pvaModality' => 'Administración de Lotería',
            'activationDate' => ($signedAt ?? now())->timezone('Europe/Madrid')->format('d/m/Y'),
            'signedAt' => $signedAt,
            'signerName' => $signerName !== '' ? $signerName : '—',
            'signerNif' => $representativeNif !== '' ? $representativeNif : '—',
            'signerRole' => 'Titular / Representante',
            'isSigned' => $isSigned,
            'acceptanceDate' => $isSigned
                ? $signedAt->timezone('Europe/Madrid')->format('d/m/Y H:i').' (Europe/Madrid)'
                : '—',
            'acceptanceTimestamp' => $isSigned
                ? $signedAt->timezone('Europe/Madrid')->format('d/m/Y H:i:s').' (Europe/Madrid)'
                : '—',
            'acceptanceIp' => $isSigned
                ? (trim((string) ($signature['signer_ip'] ?? '')) ?: '—')
                : '—',
            'partilotSignerName' => 'Administrador Único',
            'partilotSignerRole' => 'Administrador Único',
            'forPdf' => true,
        ];
    }

    /** DNI (8 dígitos + letra) o NIE (X/Y/Z + 7 dígitos + letra); excluye CIF de sociedades. */
    public static function isPersonalDocument(string $document): bool
    {
        return (bool) preg_match('/^([0-9]{8}|[XYZ][0-9]{7})[A-Z]$/', strtoupper(trim($document)));
    }

    public function textHash(Administration $administration): string
    {
        $html = $this->documents->renderHtml(
            'contracts.administration_saas_content',
            $this->buildViewData($administration)
        );

        return hash('sha256', $html);
    }

    public function previewPdfBinary(Administration $administration): string
    {
        return $this->documents->renderPdfBinary(
            'contracts.administration_saas_pdf',
            $this->buildViewData($administration->loadMissing(['manager.user']))
        );
    }

    /** @return int[] */
    public function pendingAdministrationIdsForUser(User $user): array
    {
        if ($user->isSuperAdmin()) {
            return [];
        }

        $ids = [];

        if ($user->isAdministrationPanelAccount() && $user->panel_account_id) {
            $ids[] = (int) $user->panel_account_id;
        }

        if ($user->isAdministration() && ! $user->isPanelAccount()) {
            $ids = array_merge($ids, $user->accessibleAdministrationIds());
        }

        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return [];
        }

        return Administration::query()
            ->whereIn('id', $ids)
            ->where('contract_status', Administration::CONTRACT_PENDING)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function userMustSignBeforeAccess(User $user): bool
    {
        return $this->pendingAdministrationIdsForUser($user) !== [];
    }

    public function firstPendingAdministrationForUser(User $user): ?Administration
    {
        $ids = $this->pendingAdministrationIdsForUser($user);
        if ($ids === []) {
            return null;
        }

        return Administration::query()->find($ids[0]);
    }

    public function userCanAccessAdministrationContract(User $user, Administration $administration): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return in_array((int) $administration->id, $this->pendingAdministrationIdsForUser($user), true)
            || in_array((int) $administration->id, $user->accessibleAdministrationIds(), true);
    }
}
