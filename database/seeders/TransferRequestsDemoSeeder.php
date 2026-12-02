<?php

namespace Database\Seeders;

use App\Models\Administration;
use App\Models\Entity;
use App\Models\ParticipationCollection;
use App\Models\ParticipationDonation;
use App\Models\PartilotBillingSetting;
use App\Models\SepaPaymentBeneficiary;
use App\Models\SepaPaymentOrder;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransferRequestsDemoSeeder extends Seeder
{
    private int $ibanSeq = 100001;

    public function run(): void
    {
        $users = User::query()->whereNotNull('email')->orderBy('id')->get();
        $entities = Entity::query()->orderBy('id')->get();
        $admins = Administration::query()->orderBy('id')->get();
        $superAdminId = User::query()->where('role', User::ROLE_SUPER_ADMIN)->value('id') ?? $users->first()?->id;

        if ($users->isEmpty() || $entities->isEmpty() || $admins->isEmpty()) {
            $this->command?->error('Faltan usuarios, entidades o administraciones en BD para generar datos de prueba.');
            return;
        }

        // Asegurar IBAN y email válidos en Administraciones y PartilotBillingSetting
        foreach ($admins as $idx => $admin) {
            $updates = [];
            if (empty($admin->account) || strlen(preg_replace('/\s+/', '', (string) $admin->account)) < 24) {
                $updates['account'] = $this->makeSpanishIban('2100', '0418', 400000 + $idx);
            }
            if (empty($admin->nif_cif)) {
                $updates['nif_cif'] = 'B'.str_pad((string) (27000100 + $idx), 8, '0', STR_PAD_LEFT);
            }
            if (empty($admin->email)) {
                $updates['email'] = 'admin'.($idx + 1).'@administracion-demo.test';
            }
            if ($updates !== []) {
                $admin->update($updates);
            }
        }
        $admins = Administration::query()->orderBy('id')->get();

        $billing = PartilotBillingSetting::query()->first();
        $debtorIban = $this->makeSpanishIban('2100', '0418', 51332);
        if ($billing && \Illuminate\Support\Facades\Schema::hasColumn('partilot_billing_settings', 'iban')) {
            if (empty($billing->iban) || strlen(preg_replace('/\s+/', '', (string) $billing->iban)) < 24) {
                $billing->update(['iban' => $debtorIban]);
            } else {
                $debtorIban = strtoupper(preg_replace('/\s+/', '', (string) $billing->iban));
            }
        }

        $debtorName = $billing?->legal_name ?: 'PARTILOT S.L.';
        $debtorNif = $billing?->nif_cif ?: 'B12345678';
        $debtorAddress = $billing?->address ?: 'Calle Mayor 10, Madrid';

        $amountsPool = [20.00, 20.00, 40.00, 40.00, 60.00, 80.00, 100.00, 120.00, 160.00, 200.00];
        $codeAmountsPool = [10.00, 20.00, 20.00, 40.00, 60.00];
        $firstNames = ['Laura', 'Carlos', 'Marta', 'Javier', 'Lucía', 'David', 'Elena', 'Pablo', 'Sofía', 'Diego', 'Carmen', 'Raúl', 'Paula', 'Andrés', 'Beatriz', 'Sergio', 'Nuria', 'Iván'];
        $lastNames = ['García López', 'Martínez Ruiz', 'Sánchez Pérez', 'Fernández Gil', 'Gómez Castro', 'Rodríguez Vega', 'Díaz Navarro', 'Moreno Ramos', 'Álvarez Cruz', 'Romero León', 'Vázquez Soto', 'Blanco Pardo'];

        DB::transaction(function () use (
            $users, $entities, $admins, $superAdminId,
            $debtorName, $debtorNif, $debtorIban, $debtorAddress,
            $amountsPool, $codeAmountsPool, $firstNames, $lastNames
        ) {
            $userCount = $users->count();
            $entityCount = $entities->count();
            $adminCount = $admins->count();
            $uCursor = 0;

            $pickUser = function () use ($users, $userCount, &$uCursor) {
                $u = $users[$uCursor % $userCount];
                $uCursor++;
                return $u;
            };

            $makePerson = function (int $seed, User $user) use ($firstNames, $lastNames) {
                $fn = $firstNames[$seed % count($firstNames)];
                $ln = $lastNames[($seed * 3) % count($lastNames)];
                $nifNum = 10000000 + (($seed * 7919) % 89000000);
                $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
                $nif = $nifNum.$letters[$nifNum % 23];

                return [$fn, $ln, $nif];
            };

            // =================================================================
            // 1. 40 TRANSFERENCIAS PENDIENTES (28 usuarios + 12 códigos Adm.)
            // =================================================================
            $repeatUsers = [
                $users[1 % $userCount],
                $users[2 % $userCount],
                $users[3 % $userCount],
            ];

            for ($i = 0; $i < 28; $i++) {
                $user = $i < 6 ? $repeatUsers[$i % 3] : $pickUser();
                [$fn, $ln, $nif] = $makePerson(100 + $user->id, $user);
                $when = now()->subDays(10 - intdiv($i, 3))->subHours($i % 8)->subMinutes(($i * 7) % 55);
                $amt = $amountsPool[$i % count($amountsPool)];

                ParticipationCollection::create([
                    'user_id' => $user->id,
                    'nombre' => $fn,
                    'apellidos' => $ln,
                    'nif' => $nif,
                    'iban' => $this->makeSpanishIban('0049', '1500', $this->ibanSeq++),
                    'importe_total' => $amt,
                    'status' => ParticipationCollection::STATUS_VERIFIED,
                    'verified_at' => $when,
                    'sepa_payment_order_id' => null,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
            }

            for ($i = 0; $i < 12; $i++) {
                $user = $pickUser();
                $entity = $entities[$i % $entityCount];
                $admin = $admins[$i % min(3, $adminCount)];
                [$fn, $ln, $nif] = $makePerson(500 + $i, $user);
                $when = now()->subDays(8 - intdiv($i, 2))->subHours(($i * 2) % 10);
                $amt = $codeAmountsPool[$i % count($codeAmountsPool)];

                ParticipationDonation::create([
                    'user_id' => $user->id,
                    'entity_id' => $entity->id,
                    'target_administration_id' => $admin->id,
                    'sepa_payment_order_id' => null,
                    'code_sepa_paid_at' => null,
                    'nombre' => $fn,
                    'apellidos' => $ln,
                    'nif' => $nif,
                    'importe_donacion' => 0,
                    'importe_codigo' => $amt,
                    'codigo_recarga' => 'REC-PEND-'.strtoupper(substr(md5('p'.$i.uniqid()), 0, 8)),
                    'anonima' => false,
                    'certificado_fiscal' => false,
                    'donated_at' => $when,
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);
            }

            // =================================================================
            // 2. 5 REMESAS SEPA + 150 TRANSFERENCIAS PROCESADAS
            // =================================================================
            $remittanceSpecs = [
                // 3 pagadas
                ['days_ago' => 18, 'paid' => true,  'exported' => true,  'users' => 30, 'codes' => 5, 'note' => 'Remesa semanal #1 (Pagada por banco)'],
                ['days_ago' => 13, 'paid' => true,  'exported' => true,  'users' => 29, 'codes' => 6, 'note' => 'Remesa semanal #2 (Pagada por banco)'],
                ['days_ago' => 8,  'paid' => true,  'exported' => true,  'users' => 25, 'codes' => 5, 'note' => 'Remesa semanal #3 (Pagada por banco)'],
                // 4ª exportada pero NO pagada
                ['days_ago' => 2,  'paid' => false, 'exported' => true,  'users' => 21, 'codes' => 4, 'note' => 'Remesa semanal #4 (Exportada, pendiente confirmación banco)'],
                // 5ª sin tocar (ni exportada ni pagada)
                ['days_ago' => 0,  'paid' => false, 'exported' => false, 'users' => 20, 'codes' => 5, 'note' => 'Remesa semanal #5 (Recién generada, sin exportar)'],
            ];

            $createdOrders = [];

            foreach ($remittanceSpecs as $rIdx => $spec) {
                $createdAt = now()->subDays($spec['days_ago'])->subHours(3);
                $exportedAt = $spec['exported'] ? (clone $createdAt)->addHours(1) : null;
                $paidAt = $spec['paid'] ? (clone $createdAt)->addHours(26) : null;

                $order = SepaPaymentOrder::create([
                    'administration_id' => $admins[0]->id,
                    'message_id' => SepaPaymentOrder::generateMessageId(),
                    'creation_date' => $createdAt,
                    'execution_date' => $createdAt->toDateString(),
                    'number_of_transactions' => 0,
                    'control_sum' => 0,
                    'payment_info_id' => SepaPaymentOrder::generateMessageId(),
                    'batch_booking' => true,
                    'charge_bearer' => 'SLEV',
                    'debtor_name' => $debtorName,
                    'debtor_nif_cif' => $debtorNif,
                    'debtor_iban' => $debtorIban,
                    'debtor_address' => $debtorAddress,
                    'exported_at' => $exportedAt,
                    'modified_after_export_at' => null,
                    'status' => $spec['paid'] ? 'listo' : 'draft',
                    'notes' => $spec['note'],
                    'created_at' => $createdAt,
                    'updated_at' => $paidAt ?? $exportedAt ?? $createdAt,
                ]);

                $txCount = 0;
                $controlSum = 0.0;

                // Transferencias de usuarios
                for ($u = 0; $u < $spec['users']; $u++) {
                    $user = $pickUser();
                    [$fn, $ln, $nif] = $makePerson(1000 + $rIdx * 100 + $u, $user);
                    $reqWhen = (clone $createdAt)->subHours(12 + ($u % 36));
                    $amt = $amountsPool[($rIdx + $u) % count($amountsPool)];
                    $iban = $this->makeSpanishIban('0182', '2370', $this->ibanSeq++);

                    $col = ParticipationCollection::create([
                        'user_id' => $user->id,
                        'nombre' => $fn,
                        'apellidos' => $ln,
                        'nif' => $nif,
                        'iban' => $iban,
                        'importe_total' => $amt,
                        'status' => $spec['paid'] ? ParticipationCollection::STATUS_PAID : ParticipationCollection::STATUS_VERIFIED,
                        'verified_at' => $reqWhen,
                        'sepa_payment_order_id' => $order->id,
                        'created_at' => $reqWhen,
                        'updated_at' => $paidAt ?? $createdAt,
                    ]);

                    SepaPaymentBeneficiary::create([
                        'sepa_payment_order_id' => $order->id,
                        'participation_collection_id' => $col->id,
                        'beneficiary_type' => 'user',
                        'administration_id' => null,
                        'donation_ids' => null,
                        'end_to_end_id' => SepaPaymentBeneficiary::generateEndToEndId(),
                        'amount' => $amt,
                        'currency' => 'EUR',
                        'creditor_name' => $fn.' '.$ln,
                        'creditor_nif_cif' => $nif,
                        'creditor_iban' => $iban,
                        'purpose_code' => 'CASH',
                        'remittance_info' => 'Premio Partilot solicitud #'.$col->id,
                        'status' => $spec['paid'] ? SepaPaymentBeneficiary::STATUS_PAID : SepaPaymentBeneficiary::STATUS_PENDING,
                        'paid_at' => $paidAt,
                        'created_at' => $createdAt,
                        'updated_at' => $paidAt ?? $createdAt,
                    ]);

                    $txCount++;
                    $controlSum += $amt;
                }

                // Códigos de recarga agrupados por Administración (2 Administraciones por remesa)
                $groupedByAdmin = [];
                for ($c = 0; $c < $spec['codes']; $c++) {
                    $user = $pickUser();
                    $entity = $entities[$c % $entityCount];
                    $admin = $admins[($rIdx + $c) % min(2, $adminCount)];
                    [$fn, $ln, $nif] = $makePerson(2000 + $rIdx * 50 + $c, $user);
                    $reqWhen = (clone $createdAt)->subHours(10 + ($c * 3));
                    $amt = $codeAmountsPool[($rIdx + $c) % count($codeAmountsPool)];

                    $don = ParticipationDonation::create([
                        'user_id' => $user->id,
                        'entity_id' => $entity->id,
                        'target_administration_id' => $admin->id,
                        'sepa_payment_order_id' => $order->id,
                        'code_sepa_paid_at' => $paidAt,
                        'nombre' => $fn,
                        'apellidos' => $ln,
                        'nif' => $nif,
                        'importe_donacion' => 0,
                        'importe_codigo' => $amt,
                        'codigo_recarga' => 'REC-PROC-'.strtoupper(substr(md5('c'.$rIdx.'-'.$c.uniqid()), 0, 8)),
                        'anonima' => false,
                        'certificado_fiscal' => false,
                        'donated_at' => $reqWhen,
                        'created_at' => $reqWhen,
                        'updated_at' => $paidAt ?? $createdAt,
                    ]);

                    $groupedByAdmin[$admin->id]['admin'] = $admin;
                    $groupedByAdmin[$admin->id]['ids'][] = $don->id;
                    $groupedByAdmin[$admin->id]['amount'] = ($groupedByAdmin[$admin->id]['amount'] ?? 0) + $amt;
                }

                foreach ($groupedByAdmin as $g) {
                    /** @var Administration $adm */
                    $adm = $g['admin'];
                    $amt = round((float) $g['amount'], 2);
                    $iban = strtoupper(preg_replace('/\s+/', '', (string) $adm->account));

                    SepaPaymentBeneficiary::create([
                        'sepa_payment_order_id' => $order->id,
                        'participation_collection_id' => null,
                        'beneficiary_type' => 'administration_codes',
                        'administration_id' => $adm->id,
                        'donation_ids' => $g['ids'],
                        'end_to_end_id' => SepaPaymentBeneficiary::generateEndToEndId(),
                        'amount' => $amt,
                        'currency' => 'EUR',
                        'creditor_name' => $adm->name,
                        'creditor_nif_cif' => $adm->nif_cif,
                        'creditor_iban' => $iban,
                        'purpose_code' => 'CASH',
                        'remittance_info' => 'Liquidación '.count($g['ids']).' código(s) recarga Partilot',
                        'status' => $spec['paid'] ? SepaPaymentBeneficiary::STATUS_PAID : SepaPaymentBeneficiary::STATUS_PENDING,
                        'paid_at' => $paidAt,
                        'created_at' => $createdAt,
                        'updated_at' => $paidAt ?? $createdAt,
                    ]);

                    $txCount++;
                    $controlSum += $amt;
                }

                $order->update([
                    'number_of_transactions' => $txCount,
                    'control_sum' => round($controlSum, 2),
                ]);

                $createdOrders[] = $order;
            }

            // =================================================================
            // 3. 5 ÓRDENES ELIMINADAS EN EDICIÓN DE REMESAS (4 usuarios + 1 Adm.)
            // =================================================================
            $orderForRemovedA = $createdOrders[2]; // Remesa #3
            $orderForRemovedB = $createdOrders[3]; // Remesa #4

            for ($e = 0; $e < 4; $e++) {
                $user = $pickUser();
                [$fn, $ln, $nif] = $makePerson(3000 + $e, $user);
                $targetOrder = $e < 2 ? $orderForRemovedA : $orderForRemovedB;
                $removedAt = now()->subDays(5 - $e)->subHours(2);
                $amt = $amountsPool[($e + 2) % count($amountsPool)];
                $iban = $this->makeSpanishIban('0081', '0215', $this->ibanSeq++);

                $col = ParticipationCollection::create([
                    'user_id' => $user->id,
                    'nombre' => $fn,
                    'apellidos' => $ln,
                    'nif' => $nif,
                    'iban' => $iban,
                    'importe_total' => $amt,
                    'status' => ParticipationCollection::STATUS_REVERTED,
                    'verified_at' => (clone $removedAt)->subDays(1),
                    'sepa_payment_order_id' => null,
                    'created_at' => (clone $removedAt)->subDays(1),
                    'updated_at' => $removedAt,
                ]);

                SepaPaymentBeneficiary::create([
                    'sepa_payment_order_id' => $targetOrder->id,
                    'participation_collection_id' => $col->id,
                    'beneficiary_type' => 'user',
                    'administration_id' => null,
                    'donation_ids' => null,
                    'end_to_end_id' => SepaPaymentBeneficiary::generateEndToEndId(),
                    'amount' => $amt,
                    'currency' => 'EUR',
                    'creditor_name' => $fn.' '.$ln,
                    'creditor_nif_cif' => $nif,
                    'creditor_iban' => $iban,
                    'purpose_code' => 'CASH',
                    'remittance_info' => 'Premio Partilot solicitud #'.$col->id,
                    'status' => SepaPaymentBeneficiary::STATUS_REVERTED,
                    'removed_at' => $removedAt,
                    'removed_by_user_id' => $superAdminId,
                    'created_at' => (clone $removedAt)->subHours(6),
                    'updated_at' => $removedAt,
                ]);
            }

            // 5ª orden eliminada: una Administración con IBAN corregido
            $admRem = $admins[$adminCount > 1 ? 1 : 0];
            $removedAtAdm = now()->subDay()->subHours(4);
            SepaPaymentBeneficiary::create([
                'sepa_payment_order_id' => $orderForRemovedB->id,
                'participation_collection_id' => null,
                'beneficiary_type' => 'administration_codes',
                'administration_id' => $admRem->id,
                'donation_ids' => [],
                'end_to_end_id' => SepaPaymentBeneficiary::generateEndToEndId(),
                'amount' => 80.00,
                'currency' => 'EUR',
                'creditor_name' => $admRem->name,
                'creditor_nif_cif' => $admRem->nif_cif,
                'creditor_iban' => strtoupper(preg_replace('/\s+/', '', (string) $admRem->account)),
                'purpose_code' => 'CASH',
                'remittance_info' => 'Liquidación 4 código(s) recarga Partilot',
                'status' => SepaPaymentBeneficiary::STATUS_REVERTED,
                'removed_at' => $removedAtAdm,
                'removed_by_user_id' => $superAdminId,
                'created_at' => (clone $removedAtAdm)->subHours(5),
                'updated_at' => $removedAtAdm,
            ]);
        });
    }

    /**
     * Genera un IBAN español matemáticamente válido (DC bancario + mod-97 ISO 13616).
     */
    private function makeSpanishIban(string $bank, string $branch, int $accountSeq): string
    {
        $account = str_pad((string) ($accountSeq % 10000000000), 10, '0', STR_PAD_LEFT);
        $dc1 = $this->spanishDc('00'.$bank.$branch);
        $dc2 = $this->spanishDc($account);
        $bban = $bank.$branch.$dc1.$dc2.$account;

        // ES = 14 28, + 00
        $numeric = $bban.'142800';
        $rem = 0;
        for ($i = 0, $len = strlen($numeric); $i < $len; $i++) {
            $rem = ($rem * 10 + (int) $numeric[$i]) % 97;
        }
        $check = str_pad((string) (98 - $rem), 2, '0', STR_PAD_LEFT);

        return 'ES'.$check.$bban;
    }

    private function spanishDc(string $tenDigits): string
    {
        $weights = [1, 2, 4, 8, 5, 10, 9, 7, 3, 6];
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $sum += ((int) $tenDigits[$i]) * $weights[$i];
        }
        $res = 11 - ($sum % 11);
        if ($res === 11) return '0';
        if ($res === 10) return '1';
        return (string) $res;
    }
}
