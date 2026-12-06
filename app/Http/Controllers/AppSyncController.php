<?php

namespace App\Http\Controllers;

use App\Models\Lottery;
use App\Models\LotteryResult;
use App\Models\Participation;
use App\Models\ParticipationCollection;
use App\Models\ParticipationDonation;
use App\Models\ParticipationGift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AppSyncController extends Controller
{
    /**
     * Endpoint ligero de comprobación de cambios para hidratación incremental.
     * Solo ejecuta agregados COUNT/MAX(updated_at) sin cargar relaciones ni calcular premios.
     */
    public function syncStatus(Request $request): JsonResponse
    {
        $scope = $request->query('scope'); // null (todo) | results | wallet | historial
        $wantResults = ! $scope || $scope === 'results';
        $wantWallet = ! $scope || $scope === 'wallet';
        $wantHistorial = ! $scope || $scope === 'historial';

        $payload = [
            'success' => true,
            'server_time' => now()->toIso8601String(),
            'authenticated' => false,
            /** Si false, la app no aplica el modal de acceso solo desde España. */
            'spain_location_gate' => (bool) config('partilot.spain_location_gate', false),
        ];

        $resultMax = null;
        if ($wantResults || $wantWallet) {
            $resultMax = LotteryResult::max('updated_at');
        }

        if ($wantResults) {
            $lotteryMax = Lottery::whereHas('result')->max('updated_at');
            $lotteryCount = Lottery::whereHas('result')->count();
            $resultCount = LotteryResult::count();

            $payload['results_version'] = sha1(implode('|', [
                (string) $lotteryCount,
                (string) $lotteryMax,
                (string) $resultCount,
                (string) $resultMax,
            ]));
            $payload['results_updated_at'] = $resultMax ?: $lotteryMax;
        }

        $user = $request->user('sanctum');
        if (! $user) {
            return response()->json($payload);
        }

        $payload['authenticated'] = true;
        $userId = (string) $user->id;
        $userEmail = strtolower((string) $user->email);

        $ownCount = null;
        $ownMaxUpdated = null;
        if ($wantWallet || $wantHistorial) {
            $ownCount = Participation::where('buyer_name', $userId)->count();
            $ownMaxUpdated = Participation::where('buyer_name', $userId)->max('updated_at');
        }

        if ($wantWallet) {
            $pendingGiftsQuery = ParticipationGift::query()
                ->where('status', ParticipationGift::STATUS_PENDING)
                ->where(function ($q) use ($user, $userEmail) {
                    $q->where('to_user_id', $user->id)
                        ->orWhere(function ($q2) use ($userEmail) {
                            $q2->whereNull('to_user_id')
                                ->whereRaw('LOWER(to_email) = ?', [$userEmail]);
                        });
                });
            $pendingGiftsCount = (clone $pendingGiftsQuery)->count();
            $pendingGiftsMax = (clone $pendingGiftsQuery)->max('updated_at');

            $payload['wallet_version'] = sha1(implode('|', [
                (string) $ownCount,
                (string) $ownMaxUpdated,
                (string) $pendingGiftsCount,
                (string) $pendingGiftsMax,
                (string) $resultMax,
            ]));
        }

        if ($wantHistorial) {
            $giftsSentCount = ParticipationGift::where('from_user_id', $user->id)->count();
            $giftsSentMax = ParticipationGift::where('from_user_id', $user->id)->max('updated_at');

            $giftsRecCount = ParticipationGift::where('to_user_id', $user->id)->count();
            $giftsRecMax = ParticipationGift::where('to_user_id', $user->id)->max('updated_at');

            $collectionsCount = ParticipationCollection::where('user_id', $user->id)->count();
            $collectionsMax = ParticipationCollection::where('user_id', $user->id)->max('updated_at');

            $donationsCount = ParticipationDonation::where('user_id', $user->id)->count();
            $donationsMax = ParticipationDonation::where('user_id', $user->id)->max('updated_at');

            $payload['historial_version'] = sha1(implode('|', [
                (string) $ownCount,
                (string) $ownMaxUpdated,
                (string) $giftsSentCount,
                (string) $giftsSentMax,
                (string) $giftsRecCount,
                (string) $giftsRecMax,
                (string) $collectionsCount,
                (string) $collectionsMax,
                (string) $donationsCount,
                (string) $donationsMax,
            ]));
        }

        if (! $scope) {
            try {
                $payload['notifications_unread'] = DB::table('app_notifications')
                    ->where('user_id', $user->id)
                    ->whereNull('read_at')
                    ->count();
            } catch (\Throwable $e) {
                $payload['notifications_unread'] = 0;
            }
        }

        return response()->json($payload);
    }
}
