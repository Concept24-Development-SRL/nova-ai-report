<?php

namespace Concept24\NovaAiReport\Http\Controllers;

use App\Models\User;
use App\Modules\Catalog\Models\BasketDatabase;
use Carbon\Carbon;
use Concept24\NovaAiReport\Http\Support\DateRangeRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Analist BI › Vânzări › coșuri abandonate: lista pe episod (cu filtre), exportul CSV și ce a făcut automatizarea „Coș abandonat”.
 * Datele clientului (nume, email) se văd doar de Super Admin, ca intrarea „Coșuri abandonate” din meniul CMS.
 */
class AbandonedCartsController extends Controller
{
    private const PER_PAGE = 50;

    private const FILTERS = ['all', 'account', 'guest', 'recovered', 'open'];

    public function index(Request $request): JsonResponse
    {
        if (! Schema::hasTable('kpi_abandoned_carts')) {
            return response()->json(['rows' => [], 'total' => 0, 'page' => 1, 'per_page' => self::PER_PAGE, 'can_see_customer' => $this->canSeeCustomer($request)]);
        }

        $query       = $this->episodes($request);
        $total       = (clone $query)->count();
        $page        = max(1, (int) $request->input('page', 1));
        $episodes    = $query->orderByDesc('a.abandoned_at')->orderByDesc('a.id')->forPage($page, self::PER_PAGE)->get(['a.*']);
        $seeCustomer = $this->canSeeCustomer($request);

        return response()->json([
            'rows'             => $this->present($episodes, $seeCustomer),
            'total'            => $total,
            'page'             => $page,
            'per_page'         => self::PER_PAGE,
            'can_see_customer' => $seeCustomer,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $seeCustomer = $this->canSeeCustomer($request);
        $query       = Schema::hasTable('kpi_abandoned_carts') ? $this->episodes($request) : null;

        return response()->streamDownload(function () use ($query, $seeCustomer): void {
            $out      = fopen('php://output', 'w');
            $safe     = fn (string $v): string => preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            $amount   = fn (?float $v): string => $v === null ? '' : str_replace('.', ',', (string) $v);
            $reminder = ['sent' => 'Trimisă', 'control' => 'Grup de control', 'none' => 'Fără'];

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Abandonat la', 'Client', 'Email', 'Cont', 'Produse', 'Nr. produse', 'Valoare coș', 'Reamintire', 'Reamintire trimisă la',
                'Automatizare', 'Click pe mail', 'Recuperat la', 'Comanda', 'Valoare comandă', 'Ore până la recuperare',
            ], ';', escape: '');

            $query?->orderBy('a.id')->chunkById(500, function (Collection $episodes) use ($out, $seeCustomer, $safe, $amount, $reminder): void {
                foreach ($this->present($episodes, $seeCustomer) as $row) {
                    $products = collect($row['products'])->map(fn (array $p): string => $p['quantity'].' × '.$p['name'].($p['sku'] ? ' ('.$p['sku'].')' : ''))->implode('; ');

                    fputcsv($out, [
                        $row['abandoned_at'],
                        $safe((string) ($row['customer']['name'] ?? '')),
                        $safe((string) ($row['customer']['email'] ?? '')),
                        $row['has_account'] ? 'Da' : 'Nu',
                        $safe($products),
                        $row['items_count'],
                        $amount($row['cart_value']),
                        $reminder[$row['reminder']],
                        $row['reminder_sent_at'] ?? '',
                        $safe((string) ($row['flow']['name'] ?? '')),
                        $row['clicked_at']   ?? '',
                        $row['recovered_at'] ?? '',
                        $safe((string) ($row['recovered_order']['code'] ?? $row['recovered_order']['id'] ?? '')),
                        $amount($row['recovered_order']['total'] ?? null),
                        $row['minutes_to_recovery'] === null ? '' : $amount(round($row['minutes_to_recovery'] / 60, 1)),
                    ], ';', escape: '');
                }
            }, 'a.id', 'id');

            fclose($out);
        }, "cosuri-abandonate-{$from->toDateString()}-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function canSeeCustomer(Request $request): bool
    {
        return (bool) $request->user()?->hasAnyRole(['Super Admin']);
    }

    private function episodes(Request $request): Builder
    {
        ['from' => $from, 'to' => $to] = DateRangeRequest::parse($request);

        $query = DB::table('kpi_abandoned_carts as a')
            ->whereBetween('a.abandoned_at', [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()]);

        $filter = $request->input('filter', 'all');

        return match (in_array($filter, self::FILTERS, true) ? $filter : 'all') {
            'account'   => $query->whereNotNull('a.user_id'),
            'guest'     => $query->whereNull('a.user_id'),
            'recovered' => $query->whereNotNull('a.recovered_at'),
            'open'      => $query->whereNull('a.recovered_at'),
            default     => $query,
        };
    }

    /**
     * @param  Collection<int, object>  $episodes
     * @return array<int, array<string, mixed>>
     */
    private function present(Collection $episodes, bool $seeCustomer): array
    {
        if ($episodes->isEmpty()) {
            return [];
        }

        $products  = $this->products($episodes->pluck('cart_id')->unique()->all());
        $orders    = $this->orders($episodes->pluck('recovered_order_id')->filter()->unique()->all());
        $users     = $seeCustomer ? User::query()->whereIn('id', $episodes->pluck('user_id')->filter()->unique()->all())->get(['id', 'name', 'email'])->keyBy('id') : collect();
        $automated = $this->automation($episodes->pluck('id')->all());

        return $episodes->map(function (object $episode) use ($products, $orders, $users, $automated): array {
            $auto      = $automated[$episode->id] ?? ['control' => false, 'sent_at' => null, 'clicked_at' => null, 'flow' => null];
            $legacy    = $episode->reminder_sent_at;
            $sentAt    = collect([$legacy, $auto['sent_at']])->filter()->sort()->first();
            $order     = $episode->recovered_order_id ? ($orders[$episode->recovered_order_id] ?? null) : null;
            $user      = $episode->user_id ? $users->get($episode->user_id) : null;
            $minutes   = $episode->recovered_at ? max(0, (int) Carbon::parse($episode->abandoned_at)->diffInMinutes(Carbon::parse($episode->recovered_at))) : null;

            return [
                'id'                  => (int) $episode->id,
                'abandoned_at'        => $episode->abandoned_at,
                'has_account'         => $episode->user_id !== null,
                'customer'            => $user ? ['id' => (int) $user->id, 'name' => (string) $user->name, 'email' => (string) $user->email] : null,
                'items_count'         => (int) $episode->items_count,
                'cart_value'          => round((float) $episode->cart_value, 2),
                'products'            => $products[$episode->cart_id] ?? [],
                'reminder'            => $sentAt ? 'sent' : ($auto['control'] ? 'control' : 'none'),
                'reminder_sent_at'    => $sentAt,
                'flow'                => $auto['flow'],
                'clicked_at'          => $auto['clicked_at'],
                'recovered_at'        => $episode->recovered_at,
                'recovered_order'     => $order,
                'minutes_to_recovery' => $minutes,
            ];
        })->all();
    }

    /**
     * Produsele din coș (conținutul de acum al coșului, nu un instantaneu de la abandon).
     *
     * @param  array<int, string>  $cartIds
     * @return array<string, array<int, array{name: string, sku: ?string, quantity: int}>>
     */
    private function products(array $cartIds): array
    {
        if (! Schema::hasTable('cart_storage')) {
            return [];
        }

        $result = [];

        BasketDatabase::query()->whereIn('id', $cartIds)->get()->each(function (BasketDatabase $cart) use (&$result): void {
            $items = [];

            try {
                foreach ($cart->cart_data ?? [] as $item) {
                    $items[] = [
                        'name'     => (string) data_get($item, 'name', ''),
                        'sku'      => ($sku = data_get($item, 'attributes.sku')) !== null ? (string) $sku : null,
                        'quantity' => (int) data_get($item, 'quantity', 1),
                    ];
                }
            } catch (\Throwable) {
                $items = [];
            }

            $result[(string) $cart->id] = $items;
        });

        return $result;
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int|string, array{id: int, code: ?string, total: float}>
     */
    private function orders(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('site_orders')->whereIn('id', $ids)->get(['id', 'order_code', 'total_value'])
            ->mapWithKeys(fn (object $o): array => [$o->id => ['id' => (int) $o->id, 'code' => $o->order_code !== null ? (string) $o->order_code : null, 'total' => round((float) $o->total_value, 2)]])
            ->all();
    }

    /**
     * Pe episod: dacă a fost în grupul de control, primul mail trimis de automatizare, primul click și automatizarea.
     *
     * @param  array<int, int>  $episodeIds
     * @return array<int, array{control: bool, sent_at: ?string, clicked_at: ?string, flow: ?array{id: int, name: string}}>
     */
    private function automation(array $episodeIds): array
    {
        if (! Schema::hasTable('automation_enrolments') || ! Schema::hasTable('automation_messages')) {
            return [];
        }

        $enrolments = DB::table('automation_enrolments')
            ->whereIn('subject_key', array_map(fn ($id): string => 'cart_episode:'.$id, $episodeIds))
            ->get(['id', 'flow_id', 'subject_key', 'holdout']);

        if ($enrolments->isEmpty()) {
            return [];
        }

        $flows = DB::table('automation_flows')->whereIn('id', $enrolments->pluck('flow_id')->unique()->all())->pluck('name', 'id');

        $messages = DB::table('automation_messages')
            ->whereIn('enrolment_id', $enrolments->pluck('id')->all())
            ->where('holdout', 0)->whereNotNull('sent_at')
            ->get(['enrolment_id', 'sent_at', 'clicked_at'])
            ->groupBy('enrolment_id');

        $result = [];

        foreach ($enrolments as $enrolment) {
            $episode = (int) substr((string) $enrolment->subject_key, strlen('cart_episode:'));
            $sent    = $messages->get($enrolment->id, collect());
            $current = $result[$episode] ?? ['control' => false, 'sent_at' => null, 'clicked_at' => null, 'flow' => null];

            if ($enrolment->holdout) {
                $current['control'] = true;
            }

            $current['sent_at']    = collect([$current['sent_at'], $sent->min('sent_at')])->filter()->sort()->first();
            $current['clicked_at'] = collect([$current['clicked_at'], $sent->pluck('clicked_at')->filter()->min()])->filter()->sort()->first();

            if ($current['flow'] === null || $sent->isNotEmpty()) {
                $current['flow'] = ['id' => (int) $enrolment->flow_id, 'name' => (string) ($flows[$enrolment->flow_id] ?? '')];
            }

            $result[$episode] = $current;
        }

        return $result;
    }
}
