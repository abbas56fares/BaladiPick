<?php

namespace App\Http\Controllers;

use App\Models\PointTransaction;
use App\Models\Setting;
use App\Models\Shop;
use App\Services\AuditLogger;
use App\Services\InsufficientPointsException;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Points in: top-ups, corrections, and the ledger that explains every balance.
 *
 * Nothing here edits a number. A balance moves only by appending a row, so a
 * wrong balance can always be explained and a mistake is corrected by an
 * opposing row rather than by rewriting history.
 */
class AdminPointsController extends Controller
{
    public function __construct(private readonly PointsService $points) {}

    /** The global ledger — every point in and out, across all accounts. */
    public function index(Request $request)
    {
        $query = PointTransaction::with(['shop', 'user', 'order']);

        if ($reason = $request->input('reason')) {
            $query->where('reason', $reason);
        }

        if ($shopId = $request->input('shop')) {
            $query->where('shop_id', $shopId);
        }

        return view('admin.points', [
            'transactions' => $query->latest()->paginate(40)->withQueryString(),
            'reason' => $reason,
            'shops' => Shop::orderBy('shop_name')->get(['id', 'shop_name']),
            'shopId' => $shopId,
            'totalSold' => (int) PointTransaction::where('reason', PointTransaction::REASON_TOP_UP)->sum('points'),
            'totalOutstanding' => (int) Shop::sum('point_balance'),
            'pointPrice' => (float) Setting::get('point_price_usd', 1.00),
        ]);
    }

    /** One account's ledger, with its running balance. */
    public function ledger(Request $request, Shop $shop)
    {
        return view('admin.account-ledger', [
            'shop' => $shop->load('user'),
            'transactions' => $shop->pointTransactions()->with(['user', 'order'])->paginate(40),
            'ledgerTotal' => $this->points->recompute($shop),
            'drifted' => $this->points->isDrifted($shop),
        ]);
    }

    /**
     * Credit points after an external transfer.
     *
     * The reference is required: a credit with no way to tie it back to the
     * payment that caused it is the one thing that makes a ledger useless.
     */
    public function topUp(Request $request, Shop $shop)
    {
        $validated = $request->validate([
            'points' => 'required|integer|min:1|max:100000',
            'reference' => 'required|string|max:120',
            'note' => 'nullable|string|max:255',
        ]);

        $transaction = $this->points->topUp(
            $shop,
            $validated['points'],
            Auth::user(),
            $validated['reference'],
            $validated['note'] ?? null
        );

        AuditLogger::record('points.top_up', $shop, [
            'point_balance' => ['from' => $transaction->balance_after - $transaction->points, 'to' => $transaction->balance_after],
        ], $validated['reference']);

        $price = (float) Setting::get('point_price_usd', 1.00);

        return back()->with('success', sprintf(
            '%d points added to %s (worth $%s). Balance is now %d.',
            $validated['points'],
            $shop->shop_name,
            number_format($validated['points'] * $price, 2),
            $transaction->balance_after
        ));
    }

    /**
     * A correction in either direction, with a mandatory reason. Used for
     * goodwill and for undoing operator mistakes.
     */
    public function adjust(Request $request, Shop $shop)
    {
        $validated = $request->validate([
            'direction' => 'required|in:credit,debit',
            'points' => 'required|integer|min:1|max:100000',
            'note' => 'required|string|max:255',
        ]);

        $signed = $validated['direction'] === 'credit'
            ? $validated['points']
            : -$validated['points'];

        try {
            $transaction = $this->points->adjust($shop, $signed, $validated['note'], Auth::user());
        } catch (InsufficientPointsException $e) {
            return back()->with('error', 'That debit would take the balance below zero. '.$e->getMessage());
        }

        AuditLogger::record('points.adjustment', $shop, [
            'point_balance' => ['from' => $transaction->balance_after - $transaction->points, 'to' => $transaction->balance_after],
        ], $validated['note']);

        return back()->with('success', sprintf(
            '%s %d point%s %s %s. Balance is now %d.',
            $validated['direction'] === 'credit' ? 'Credited' : 'Debited',
            $validated['points'],
            $validated['points'] === 1 ? '' : 's',
            $validated['direction'] === 'credit' ? 'to' : 'from',
            $shop->shop_name,
            $transaction->balance_after
        ));
    }
}
