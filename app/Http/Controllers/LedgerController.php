<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeactivateLedgerAccountRequest;
use App\Http\Requests\DeleteLedgerAccountRequest;
use App\Http\Requests\DisburseExpenseRequest;
use App\Http\Requests\ReceiveExpenseRequest;
use App\Http\Requests\StoreLedgerAccountRequest;
use App\Http\Requests\StoreManualJournalRequest;
use App\Http\Requests\StoreOpeningBalanceRequest;
use App\Http\Requests\ToggleLedgerAccountAccountingRequest;
use App\Http\Requests\UpdateLedgerAccountRequest;
use App\Http\Requests\UpdatePurchasesVaultRequest;
use App\Http\Requests\VoidLedgerAccountMovementRequest;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Transactions;
use App\Models\Vault;
use App\Services\LedgerService;
use App\Services\VaultService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class LedgerController extends Controller
{
    protected function authorizeLedger(): void
    {
        if (!Auth::check() || !in_array((int) Auth::user()->type_id, [1, 6], true)) {
            abort(403, 'غير مسموح');
        }
    }

    public function index()
    {
        $this->authorizeLedger();

        return Inertia::render('Ledger/Index');
    }

    /**
     * Expense / commission COA account movement screen (Vaults tab drill-down).
     */
    public function expenseAccountPage(Request $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $accountId = (int) $request->get('id');
        $account = LedgerAccount::query()
            ->where('owner_id', $ownerId)
            ->where('is_active', true)
            ->findOrFail($accountId);

        if (! in_array($account->type, ['expense', 'income'], true)) {
            abort(404, 'الحساب ليس مصروفاً أو عمولة');
        }

        $ledger->ensureSystemAccounts($ownerId);
        // Pull car-purchase costs off 5100 onto مشتريات سيارات before balances/UI.
        $ledger->resolveCarPurchasesExpenseAccount($ownerId);
        $account->refresh();

        $allowsCash = $ledger->expenseAccountAllowsCashMovement($account);

        $cashVaults = app(VaultService::class)->systemQasaClientRows($ownerId)->map(fn ($row) => [
            'vault_id' => $row->vault_id,
            'id' => $row->id,
            'name' => $row->name,
            'vault_code' => $row->vault_code,
            'vault_type' => $row->vault_type,
            'balance' => $row->balance,
        ])->values();

        return Inertia::render('Vaults/ExpenseAccount', [
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name_ar ?: $account->name,
                'name_ar' => $account->name_ar,
                'type' => $account->type,
                'is_system' => (bool) $account->is_system,
                'can_disburse' => $allowsCash,
                'can_receive' => $allowsCash,
                'can_delete' => ! $account->is_system && ! $account->hasMovements() && ! $account->children()->exists(),
                'has_movements' => $account->hasMovements(),
                'balance' => $account->balance('$'),
                'balance_dinar' => $account->balance('IQD'),
            ],
            'cashVaults' => $cashVaults,
        ]);
    }

    /**
     * List expense (+ commission-like) COA accounts for Vaults UI.
     * Pass ?for_accounting=1 to return only accounts with show_in_accounting (Accounting purple chips).
     */
    public function expenseCommissionAccounts(Request $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $currency = $request->get('currency', '$') === 'IQD' ? 'IQD' : '$';
        $onlyShowInAccounting = $request->boolean('for_accounting');

        $ledger->ensureSystemAccounts($ownerId);

        $expenseParentId = LedgerAccount::query()
            ->where('owner_id', $ownerId)
            ->where('code', LedgerService::CODE_EXPENSE)
            ->where('is_active', true)
            ->value('id');

        $incomeParentId = LedgerAccount::query()
            ->where('owner_id', $ownerId)
            ->where('code', LedgerService::CODE_REVENUE)
            ->where('is_active', true)
            ->value('id');

        return Response::json([
            'accounts' => $ledger->listExpenseCommissionAccounts($ownerId, $currency, $onlyShowInAccounting),
            'suggest_expense_code' => $ledger->suggestExpenseAccountCode($ownerId, 'expense'),
            'suggest_commission_code' => $ledger->suggestExpenseAccountCode($ownerId, 'commission'),
            // Must be int|null — never optional() (JSON-encodes as {})
            'expense_parent_id' => $expenseParentId !== null ? (int) $expenseParentId : null,
            'income_parent_id' => $incomeParentId !== null ? (int) $incomeParentId : null,
            'currency' => $currency,
        ], 200);
    }

    /**
     * Toggle show_in_accounting on an expense/commission COA (Accounting purple shortcuts).
     */
    public function toggleAccountAccounting(
        ToggleLedgerAccountAccountingRequest $request,
        LedgerAccount $account,
        LedgerService $ledger
    ) {
        $ownerId = (int) Auth::user()->owner_id;
        if ((int) $account->owner_id !== $ownerId) {
            abort(403, 'غير مسموح');
        }

        $show = $request->has('show_in_accounting')
            ? (bool) $request->boolean('show_in_accounting')
            : null;

        try {
            $updated = $ledger->toggleShowInAccounting($account, $show);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر تحديث عرض الحساب في المحاسبة'], 500);
        }

        return Response::json([
            'message' => 'تم تحديث عرض الحساب في المحاسبة',
            'show_in_accounting' => (bool) $updated->show_in_accounting,
            'account' => $this->accountPayload($updated),
        ], 200);
    }

    /**
     * صرف: Dr selected expense/income COA / Cr selected cash vault.
     */
    public function disburseExpense(DisburseExpenseRequest $request, LedgerService $ledger, VaultService $vaults)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();
        $amount = round((float) $data['amount'], 2);
        $currency = $data['currency'] === 'IQD' ? 'IQD' : '$';
        $memo = trim((string) $data['memo']);
        $expenseAccountId = (int) $data['expense_ledger_account_id'];
        $vaultId = (int) $data['cash_vault_id'];

        $vault = Vault::query()->forOwner($ownerId)->findOrFail($vaultId);
        if (! $vault->isCashBox()) {
            return Response::json(['message' => 'المصدر يجب أن يكون قاصة نقدية (نقد/بنك/خزنة).'], 422);
        }
        $cashUserId = (int) ($vault->legacy_user_id ?? 0);
        if ($cashUserId <= 0) {
            return Response::json(['message' => 'القاصة غير مرتبطة بحساب تشغيلي.'], 422);
        }

        $coaPreview = $ledger->resolveExpenseOrIncomeAccount($ownerId, $expenseAccountId);
        if (! $ledger->expenseAccountAllowsCashMovement($coaPreview)) {
            return Response::json(['message' => 'مشتريات السيارات لا تُنزل من الصندوق ولا يُقبض عليها نقداً.'], 422);
        }

        try {
            $result = DB::transaction(function () use (
                $ownerId,
                $amount,
                $currency,
                $memo,
                $expenseAccountId,
                $vault,
                $cashUserId,
                $data,
                $ledger,
                $vaults
            ) {
                $created = ! empty($data['entry_date'])
                    ? Carbon::parse($data['entry_date'])->format('Y-m-d')
                    : Carbon::now()->format('Y-m-d');

                $txnAttrs = [
                    'type' => 'outUserBox',
                    'description' => $memo,
                    'amount' => $amount * -1,
                    'is_pay' => 0,
                    'morphed_id' => 0,
                    'morphed_type' => '',
                    'user_added' => Auth::id() ?? 0,
                    'created' => $created,
                    'discount' => 0,
                    'currency' => $currency,
                    'parent_id' => 0,
                    'details' => [
                        'expense_ledger_account_id' => $expenseAccountId,
                        'source' => 'expense_disbursement',
                    ],
                ];

                if (Schema::hasColumn('transactions', 'vault_id')) {
                    $txnAttrs['vault_id'] = (int) $vault->id;
                }
                $walletId = $vaults->resolveWalletIdForLegacyUser($cashUserId);
                if ($walletId) {
                    $txnAttrs['wallet_id'] = $walletId;
                } elseif (Schema::hasColumn('transactions', 'wallet_id')) {
                    $txnAttrs['wallet_id'] = null;
                }

                $transaction = Transactions::create($txnAttrs);

                $journal = $ledger->postCashDisbursement(
                    $ownerId,
                    $amount,
                    $currency,
                    $memo,
                    $transaction,
                    $cashUserId,
                    $expenseAccountId,
                    $created
                );

                if (Schema::hasColumn('transactions', 'journal_entry_id')) {
                    $transaction->forceFill(['journal_entry_id' => $journal->id])->save();
                }

                $ledger->syncWalletFromLedger($ownerId, $cashUserId);

                $coa = $ledger->resolveExpenseOrIncomeAccount($ownerId, $expenseAccountId);

                return [
                    'transaction_id' => $transaction->id,
                    'journal_entry_id' => $journal->id,
                    'voucher_no' => $journal->voucher_no,
                    'expense_balance' => $coa->balance($currency),
                    'expense_balance_dinar' => $coa->balance('IQD'),
                ];
            });
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر تسجيل صرف الحساب'], 500);
        }

        return Response::json([
            'message' => 'تم الصرف: مدين هذا الحساب / دائن القاصة النقدية',
            ...$result,
        ], 201);
    }

    /**
     * قبض: Dr selected cash vault / Cr selected expense/income COA.
     */
    public function receiveExpense(ReceiveExpenseRequest $request, LedgerService $ledger, VaultService $vaults)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();
        $amount = round((float) $data['amount'], 2);
        $currency = $data['currency'] === 'IQD' ? 'IQD' : '$';
        $memo = trim((string) $data['memo']);
        $coaAccountId = (int) $data['expense_ledger_account_id'];
        $vaultId = (int) $data['cash_vault_id'];

        $vault = Vault::query()->forOwner($ownerId)->findOrFail($vaultId);
        if (! $vault->isCashBox()) {
            return Response::json(['message' => 'المصدر يجب أن يكون قاصة نقدية (نقد/بنك/خزنة).'], 422);
        }
        $cashUserId = (int) ($vault->legacy_user_id ?? 0);
        if ($cashUserId <= 0) {
            return Response::json(['message' => 'القاصة غير مرتبطة بحساب تشغيلي.'], 422);
        }

        $coaPreview = $ledger->resolveExpenseOrIncomeAccount($ownerId, $coaAccountId);
        if (! $ledger->expenseAccountAllowsCashMovement($coaPreview)) {
            return Response::json(['message' => 'مشتريات السيارات لا تُنزل من الصندوق ولا يُقبض عليها نقداً.'], 422);
        }

        try {
            $result = DB::transaction(function () use (
                $ownerId,
                $amount,
                $currency,
                $memo,
                $coaAccountId,
                $vault,
                $cashUserId,
                $data,
                $ledger,
                $vaults
            ) {
                $created = ! empty($data['entry_date'])
                    ? Carbon::parse($data['entry_date'])->format('Y-m-d')
                    : Carbon::now()->format('Y-m-d');

                $txnAttrs = [
                    'type' => 'inUserBox',
                    'description' => $memo,
                    'amount' => $amount,
                    'is_pay' => 0,
                    'morphed_id' => 0,
                    'morphed_type' => '',
                    'user_added' => Auth::id() ?? 0,
                    'created' => $created,
                    'discount' => 0,
                    'currency' => $currency,
                    'parent_id' => 0,
                    'details' => [
                        'expense_ledger_account_id' => $coaAccountId,
                        'source' => 'expense_receipt',
                    ],
                ];

                if (Schema::hasColumn('transactions', 'vault_id')) {
                    $txnAttrs['vault_id'] = (int) $vault->id;
                }
                $walletId = $vaults->resolveWalletIdForLegacyUser($cashUserId);
                if ($walletId) {
                    $txnAttrs['wallet_id'] = $walletId;
                } elseif (Schema::hasColumn('transactions', 'wallet_id')) {
                    $txnAttrs['wallet_id'] = null;
                }

                $transaction = Transactions::create($txnAttrs);

                $journal = $ledger->postCashReceipt(
                    $ownerId,
                    $amount,
                    $currency,
                    $memo,
                    $transaction,
                    $cashUserId,
                    $coaAccountId,
                    $created
                );

                if (Schema::hasColumn('transactions', 'journal_entry_id')) {
                    $transaction->forceFill(['journal_entry_id' => $journal->id])->save();
                }

                $ledger->syncWalletFromLedger($ownerId, $cashUserId);

                $coa = $ledger->resolveExpenseOrIncomeAccount($ownerId, $coaAccountId);

                return [
                    'transaction_id' => $transaction->id,
                    'journal_entry_id' => $journal->id,
                    'voucher_no' => $journal->voucher_no,
                    'expense_balance' => $coa->balance($currency),
                    'expense_balance_dinar' => $coa->balance('IQD'),
                ];
            });
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر تسجيل قبض الحساب'], 500);
        }

        return Response::json([
            'message' => 'تم القبض: مدين القاصة النقدية / دائن هذا الحساب',
            ...$result,
        ], 201);
    }

    /**
     * حذف حساب مصروف/إيراد بلا حركات من شاشة القاصات.
     */
    public function deleteUnusedExpenseAccount(DeleteLedgerAccountRequest $request, LedgerService $ledger)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $accountId = (int) $request->validated('id');

        $account = LedgerAccount::query()
            ->where('owner_id', $ownerId)
            ->findOrFail($accountId);

        if (! in_array($account->type, ['expense', 'income'], true)) {
            return Response::json(['message' => 'الحساب ليس مصروفاً أو إيراداً.'], 422);
        }

        try {
            $deleted = $ledger->deleteUnusedAccount($ownerId, $accountId);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر حذف الحساب'], 500);
        }

        return Response::json([
            'message' => 'تم حذف الحساب بنجاح',
            'deleted' => $deleted,
        ], 200);
    }

    /**
     * Void a journal line's entry from an expense/income account screen.
     */
    public function voidExpenseMovement(VoidLedgerAccountMovementRequest $request, LedgerService $ledger)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();

        try {
            $ledger->voidExpenseAccountMovement(
                $ownerId,
                (int) $data['ledger_account_id'],
                (int) $data['journal_entry_id'],
                'حذف حركة من شاشة المصروف #'.$data['ledger_account_id']
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر حذف الحركة'], 500);
        }

        return Response::json(['message' => 'تم حذف الحركة وإلغاء القيد'], 200);
    }

    /**
     * Preview or execute repair of buggy «نقل السيارة» cash/revenue journals.
     * GET ?dry_run=1 (default) | POST with execute=1
     */
    public function repairBadCarTransfers(Request $request, LedgerService $ledger, \App\Services\MaintenanceCommandService $maintenance)
    {
        $this->authorizeLedger();
        $ownerId = (int) Auth::user()->owner_id;
        $execute = $request->boolean('execute');
        $repost = ! $request->boolean('no_repost');
        $force = $request->boolean('force');

        $cmdKey = \App\Services\MaintenanceCommandService::KEY_REPAIR_BAD_CAR_TRANSFERS;
        $cmdState = $maintenance->get($ownerId, $cmdKey);

        // Block accidental re-run unless force=1 (or preview).
        if ($execute && ! $force && ($cmdState['status'] ?? '') === 'executed') {
            $executedAt = $cmdState['executed_at'] ?? '-';

            return Response::json([
                'message' => 'تم تنفيذ هذا الأمر سابقاً في '.$executedAt.'. أرسل force=1 لإعادة التشغيل، أو احذفه من القائمة.',
                'already_executed' => true,
                'command' => $cmdState,
                'result' => null,
                'output' => $cmdState['output'] ?? '',
            ], 409);
        }

        $result = $ledger->repairBadCarClientTransfers($ownerId, ! $execute, $repost);

        $details = $result['details'] ?? [];
        $cashN = count($details['cash_hits'] ?? []);
        $revN = count($details['revenue_hits'] ?? []);
        $pairsN = count($details['pairs'] ?? []);
        $lines = [];
        $lines[] = $execute ? '[EXECUTE]' : '[DRY-RUN / معاينة]';
        $lines[] = 'قيود صندوق وهمية (Cash): '.$cashN;
        $lines[] = 'قيود إيراد وهمية (Revenue): '.$revN;
        $lines[] = 'أزواج قابلة لإعادة الترحيل (AR→AR): '.$pairsN;
        if (! empty($result['would_void'])) {
            $lines[] = 'سيتم إلغاء القيود: '.implode(', ', $result['would_void']);
        }
        if ($execute) {
            $lines[] = 'تم الإلغاء (voided): '.((int) ($result['voided'] ?? 0));
            $lines[] = 'تم إعادة الترحيل (reposted): '.((int) ($result['reposted'] ?? 0));
            $synced = $result['synced_users'] ?? [];
            if ($synced) {
                $lines[] = 'مزامنة محافظ: '.implode(', ', $synced);
            }
        }
        foreach ($details['cash_hits'] ?? [] as $row) {
            $lines[] = sprintf(
                '  CASH  JV#%s %s amt=%s client=%s date=%s',
                $row['voucher'] ?? $row['journal_id'],
                $row['currency'] ?? '$',
                $row['amount'] ?? 0,
                $row['client_id'] ?? 0,
                $row['entry_date'] ?? ''
            );
        }
        foreach ($details['revenue_hits'] ?? [] as $row) {
            $lines[] = sprintf(
                '  REV   JV#%s %s amt=%s client=%s date=%s',
                $row['voucher'] ?? $row['journal_id'],
                $row['currency'] ?? '$',
                $row['amount'] ?? 0,
                $row['client_id'] ?? 0,
                $row['entry_date'] ?? ''
            );
        }
        foreach ($details['pairs'] ?? [] as $pair) {
            $lines[] = sprintf(
                '  PAIR  from=%s → to=%s amt=%s',
                $pair['from_client_id'] ?? 0,
                $pair['to_client_id'] ?? 0,
                $pair['amount'] ?? 0
            );
        }
        if ($cashN === 0 && $revN === 0) {
            $lines[] = 'لا توجد قيود نقل سيارة خاطئة.';
        }

        $output = implode("\n", $lines);
        $message = $execute
            ? 'تم حذف قيود النقل الخاطئة'.($repost ? ' وإعادة ترحيل الذمم' : '')
            : 'معاينة فقط — أرسل execute=1 للتطبيق';

        $command = $cmdState;
        if ($execute) {
            $summary = sprintf('voided=%d reposted=%d cash=%d revenue=%d', (int) ($result['voided'] ?? 0), (int) ($result['reposted'] ?? 0), $cashN, $revN);
            $command = $maintenance->markExecuted($ownerId, $cmdKey, $summary, $output);
        }

        return Response::json([
            'message' => $message,
            'result' => $result,
            'output' => $output,
            'command' => $command,
            'already_executed' => false,
        ], 200);
    }

    /**
     * List / dismiss / restore Settings maintenance commands.
     */
    public function maintenanceCommands(Request $request, \App\Services\MaintenanceCommandService $maintenance)
    {
        $this->authorizeLedger();
        $ownerId = (int) Auth::user()->owner_id;
        $includeDismissed = $request->boolean('include_dismissed');

        return Response::json([
            'commands' => $maintenance->listForOwner($ownerId, $includeDismissed),
        ], 200);
    }

    public function dismissMaintenanceCommand(Request $request, \App\Services\MaintenanceCommandService $maintenance)
    {
        $this->authorizeLedger();
        $ownerId = (int) Auth::user()->owner_id;
        $key = (string) $request->input('key', '');

        try {
            $command = $maintenance->dismiss($ownerId, $key);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        }

        return Response::json([
            'message' => 'تم إخفاء الأمر من القائمة',
            'command' => $command,
            'commands' => $maintenance->listForOwner($ownerId),
        ], 200);
    }

    public function restoreMaintenanceCommand(Request $request, \App\Services\MaintenanceCommandService $maintenance)
    {
        $this->authorizeLedger();
        $ownerId = (int) Auth::user()->owner_id;
        $key = (string) $request->input('key', '');

        try {
            $command = $maintenance->restore($ownerId, $key);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        }

        return Response::json([
            'message' => 'تمت إعادة الأمر للقائمة',
            'command' => $command,
            'commands' => $maintenance->listForOwner($ownerId),
        ], 200);
    }

    public function chartOfAccounts(Request $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $currencyFilter = $this->normalizeChartCurrencyFilter($request->get('currency', '$'));
        $showBoth = $currencyFilter === 'both';
        $q = trim((string) $request->get('q', ''));

        $ledger->ensureSystemAccounts($ownerId);

        $allAccounts = LedgerAccount::query()
            ->where('owner_id', $ownerId)
            ->where('is_active', true)
            ->withCount('lines')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($inner) use ($q) {
                    $inner->where('code', 'like', "%{$q}%")
                        ->orWhere('name', 'like', "%{$q}%")
                        ->orWhere('name_ar', 'like', "%{$q}%");
                });
            })
            ->orderBy('code')
            ->get();

        // Parent picker needs the full chart (not currency-filtered).
        $parentOptions = $allAccounts->map(fn (LedgerAccount $a) => [
            'id' => $a->id,
            'code' => $a->code,
            'name' => $a->name_ar ?: $a->name,
            'type' => $a->type,
        ])->values()->all();

        $accounts = $showBoth
            ? $allAccounts
            : $allAccounts->filter(fn (LedgerAccount $a) => $this->accountMatchesCurrencyFilter($a, $currencyFilter))->values();

        $depthById = $this->accountDepthMap($accounts);

        $rawSums = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.owner_id', $ownerId)
            ->whereNull('journal_entries.deleted_at')
            ->whereIn('journal_lines.ledger_account_id', $allAccounts->pluck('id')->all())
            ->groupBy('journal_lines.ledger_account_id', 'journal_lines.currency')
            ->select(
                'journal_lines.ledger_account_id',
                'journal_lines.currency',
                DB::raw('SUM(journal_lines.debit) as total_debit'),
                DB::raw('SUM(journal_lines.credit) as total_credit')
            )
            ->get()
            ->groupBy('ledger_account_id');

        $computeBalance = function (LedgerAccount $account, string $cur) use ($rawSums): float {
            $subset = $rawSums->get($account->id, collect())->where('currency', $cur);
            $debit = (float) $subset->sum('total_debit');
            $credit = (float) $subset->sum('total_credit');
            return in_array($account->type, ['liability', 'equity', 'income'], true)
                ? round($credit - $debit, 2)
                : round($debit - $credit, 2);
        };

        $typeOrder = ['asset', 'liability', 'equity', 'income', 'expense'];
        $typeLabels = [
            'asset' => 'الأصول',
            'liability' => 'الخصوم',
            'equity' => 'حقوق الملكية',
            'income' => 'الإيرادات',
            'expense' => 'المصاريف',
        ];

        $groups = [];
        foreach ($typeOrder as $type) {
            $typed = $accounts->where('type', $type)->values();
            $ordered = $this->orderAccountsByTree($typed);
            $items = $ordered->map(function (LedgerAccount $account) use ($currencyFilter, $showBoth, $depthById, $computeBalance) {
                $hasMovements = ((int) ($account->lines_count ?? 0)) > 0;
                $balanceCurrency = $showBoth
                    ? ($account->currency === 'IQD' ? 'IQD' : '$')
                    : $currencyFilter;

                return [
                    'id' => $account->id,
                    'code' => $account->code,
                    'name' => $account->name_ar ?: $account->name,
                    'name_ar' => $account->name_ar,
                    'name_en' => $account->name,
                    'type' => $account->type,
                    'currency' => $account->currency,
                    'parent_id' => $account->parent_id,
                    'depth' => $depthById[$account->id] ?? 0,
                    'is_system' => (bool) $account->is_system,
                    'has_movements' => $hasMovements,
                    'can_edit_code' => ! $account->is_system && ! $hasMovements,
                    'balance' => $computeBalance($account, $balanceCurrency),
                    'balance_usd' => $showBoth ? $computeBalance($account, '$') : null,
                    'balance_iqd' => $showBoth ? $computeBalance($account, 'IQD') : null,
                ];
            })->all();

            if (count($items) === 0) {
                continue;
            }

            $group = [
                'type' => $type,
                'label' => $typeLabels[$type],
                'accounts' => $items,
            ];

            if ($showBoth) {
                // Keep USD / IQD section totals separate — never mix amounts.
                $group['total'] = round(array_sum(array_map(
                    fn (array $row) => (float) ($row['balance_usd'] ?? 0),
                    $items
                )), 2);
                $group['total_iqd'] = round(array_sum(array_map(
                    fn (array $row) => (float) ($row['balance_iqd'] ?? 0),
                    $items
                )), 2);
            } else {
                $group['total'] = round(array_sum(array_column($items, 'balance')), 2);
                $group['total_iqd'] = null;
            }

            $groups[] = $group;
        }

        return Response::json([
            'groups' => $groups,
            'parent_options' => $parentOptions,
            'currency' => $currencyFilter,
        ], 200);
    }

    public function storeAccount(StoreLedgerAccountRequest $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();

        try {
            $account = $ledger->createAccount($ownerId, $data);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return Response::json(['message' => 'تعذر إنشاء الحساب'], 500);
        }

        return Response::json([
            'message' => 'تم إضافة الحساب بنجاح',
            'account' => $this->accountPayload($account),
        ], 201);
    }

    public function updateAccount(UpdateLedgerAccountRequest $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();
        $accountId = (int) $data['id'];
        unset($data['id']);

        try {
            $account = $ledger->updateAccount($ownerId, $accountId, $data);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return Response::json(['message' => 'تعذر تحديث الحساب'], 500);
        }

        return Response::json([
            'message' => 'تم تحديث الحساب بنجاح',
            'account' => $this->accountPayload($account),
        ], 200);
    }

    public function deactivateAccount(DeactivateLedgerAccountRequest $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;

        try {
            $account = $ledger->deactivateAccount(
                $ownerId,
                (int) $request->validated('id')
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return Response::json(['message' => 'تعذر إيقاف الحساب'], 500);
        }

        return Response::json([
            'message' => 'تم إيقاف الحساب بنجاح (لن يظهر في شجرة الحسابات)',
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'is_active' => (bool) $account->is_active,
            ],
        ], 200);
    }

    public function trialBalance(Request $request, LedgerService $ledger)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $currency = $this->normalizeReportCurrency($request->get('currency', '$'));
        $from = $request->get('from');
        $to = $request->get('to');
        $q = trim((string) $request->get('q', ''));

        $ledger->ensureSystemAccounts($ownerId);

        $accounts = LedgerAccount::query()
            ->where('owner_id', $ownerId)
            ->where('is_active', true)
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($inner) use ($q) {
                    $inner->where('code', 'like', "%{$q}%")
                        ->orWhere('name', 'like', "%{$q}%")
                        ->orWhere('name_ar', 'like', "%{$q}%");
                });
            })
            ->orderBy('code')
            ->get();

        $ids = $accounts->pluck('id')->all();

        $totalsMap = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.owner_id', $ownerId)
            ->where('journal_lines.currency', $currency)
            ->whereNull('journal_entries.deleted_at')
            ->whereIn('journal_lines.ledger_account_id', $ids)
            ->when($from && $to, fn ($q) => $q->whereBetween('journal_entries.entry_date', [$from, $to]))
            ->groupBy('journal_lines.ledger_account_id')
            ->select(
                'journal_lines.ledger_account_id',
                DB::raw('SUM(journal_lines.debit) as total_debit'),
                DB::raw('SUM(journal_lines.credit) as total_credit')
            )
            ->get()
            ->keyBy('ledger_account_id');

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($accounts as $account) {
            $t = $totalsMap->get($account->id);
            if (! $t) {
                continue;
            }

            $debit = round((float) $t->total_debit, 2);
            $credit = round((float) $t->total_credit, 2);

            if ($debit == 0.0 && $credit == 0.0) {
                continue;
            }

            $balance = in_array($account->type, ['liability', 'equity', 'income'], true)
                ? round($credit - $debit, 2)
                : round($debit - $credit, 2);

            $rows[] = [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name_ar ?: $account->name,
                'type' => $account->type,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
            ];

            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        return Response::json([
            'rows' => $rows,
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'currency' => $currency,
        ], 200);
    }

    public function accountLedger(Request $request)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $accountId = (int) $request->get('account_id');
        $currency = $this->normalizeReportCurrency($request->get('currency', '$'));
        $from = $request->get('from');
        $to = $request->get('to');

        $account = LedgerAccount::where('owner_id', $ownerId)->findOrFail($accountId);

        // Viewing general expenses: ensure car purchases no longer sit on 5100.
        if ($account->code === LedgerService::CODE_EXPENSE) {
            app(LedgerService::class)->reclassifyMispostedCarPurchaseExpenses($ownerId);
            // Reload not needed for lines query below (filter by account id).
        } elseif ($account->code === LedgerService::CODE_CAR_PURCHASES
            || str_contains((string) ($account->name_ar ?? ''), 'مشتريات سيارات')) {
            app(LedgerService::class)->resolveCarPurchasesExpenseAccount($ownerId);
        }

        $openingQuery = JournalLine::query()
            ->where('journal_lines.ledger_account_id', $account->id)
            ->where('journal_lines.currency', $currency)
            ->whereHas('entry', function ($query) use ($ownerId, $from) {
                $query->where('owner_id', $ownerId);
                if ($from) {
                    $query->where('entry_date', '<', $from);
                } else {
                    $query->whereRaw('1 = 0');
                }
            });

        $openingDebit = (float) (clone $openingQuery)->sum('journal_lines.debit');
        $openingCredit = (float) (clone $openingQuery)->sum('journal_lines.credit');
        $running = in_array($account->type, ['liability', 'equity', 'income'], true)
            ? round($openingCredit - $openingDebit, 2)
            : round($openingDebit - $openingCredit, 2);

        $lines = JournalLine::query()
            ->with(['entry:id,voucher_no,entry_date,memo,source,reference_type,reference_id'])
            ->where('journal_lines.ledger_account_id', $account->id)
            ->where('journal_lines.currency', $currency)
            ->whereHas('entry', function ($query) use ($ownerId, $from, $to) {
                $query->where('owner_id', $ownerId);
                if ($from && $to) {
                    $query->whereBetween('entry_date', [$from, $to]);
                }
            })
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->orderBy('journal_entries.entry_date')
            ->orderBy('journal_lines.id')
            ->select('journal_lines.*')
            ->get();

        $entryIds = $lines->pluck('journal_entry_id')->unique()->filter()->values();
        $txByJournalEntry = collect();
        $txById = collect();
        if ($entryIds->isNotEmpty()) {
            $txByJournalEntry = Transactions::query()
                ->whereIn('journal_entry_id', $entryIds)
                ->get()
                ->keyBy('journal_entry_id');

            $refTxnIds = $lines
                ->map(function (JournalLine $line) {
                    $entry = $line->entry;
                    if (! $entry || ! $entry->reference_id) {
                        return null;
                    }
                    $type = (string) ($entry->reference_type ?? '');
                    if ($type === Transactions::class || str_ends_with($type, '\\Transactions')) {
                        return (int) $entry->reference_id;
                    }

                    return null;
                })
                ->filter()
                ->unique()
                ->values();

            if ($refTxnIds->isNotEmpty()) {
                $txById = Transactions::query()
                    ->whereIn('id', $refTxnIds)
                    ->get()
                    ->keyBy('id');
            }
        }

        $allTx = $txByJournalEntry->values()->merge($txById->values())->unique('id');
        $legacyByVault = collect();
        $legacyByWallet = collect();
        $vaultIds = $allTx->pluck('vault_id')->filter()->unique()->values();
        if ($vaultIds->isNotEmpty() && Schema::hasTable('vaults')) {
            $legacyByVault = Vault::query()
                ->whereIn('id', $vaultIds)
                ->pluck('legacy_user_id', 'id');
        }
        $walletIds = $allTx->pluck('wallet_id')->filter()->unique()->values();
        if ($walletIds->isNotEmpty() && Schema::hasTable('wallets')) {
            $legacyByWallet = DB::table('wallets')
                ->whereIn('id', $walletIds)
                ->pluck('user_id', 'id');
        }

        $rows = [];
        foreach ($lines as $line) {
            $delta = in_array($account->type, ['liability', 'equity', 'income'], true)
                ? ((float) $line->credit - (float) $line->debit)
                : ((float) $line->debit - (float) $line->credit);
            $running = round($running + $delta, 2);

            $debit = (float) $line->debit;
            $credit = (float) $line->credit;
            // Expense Dr (cash out) → وصل صرف; Cr (refund/in) → وصل قبض.
            // Same debit rule for income lines that hit this screen.
            $isPayment = $debit > 0 && $debit >= $credit;

            $transaction = $txByJournalEntry->get($line->journal_entry_id);
            if (! $transaction && $line->entry?->reference_id) {
                $refType = (string) ($line->entry->reference_type ?? '');
                if ($refType === Transactions::class || str_ends_with($refType, '\\Transactions')) {
                    $transaction = $txById->get((int) $line->entry->reference_id);
                }
            }

            $printUserId = null;
            if ($transaction) {
                if ($transaction->vault_id && $legacyByVault->has($transaction->vault_id)) {
                    $printUserId = (int) $legacyByVault->get($transaction->vault_id) ?: null;
                }
                if (! $printUserId && $transaction->wallet_id && $legacyByWallet->has($transaction->wallet_id)) {
                    $printUserId = (int) $legacyByWallet->get($transaction->wallet_id) ?: null;
                }
            }

            $rows[] = [
                'id' => $line->id,
                'journal_entry_id' => (int) $line->journal_entry_id,
                'transaction_id' => $transaction?->id ? (int) $transaction->id : null,
                'print_user_id' => $printUserId,
                // print=3 → receiptPayment (وصل صرف); print=2 → receipt (وصل قبض)
                'voucher_kind' => $isPayment ? 'payment' : 'receipt',
                'print' => $isPayment ? 3 : 2,
                'can_void' => true,
                'date' => optional($line->entry?->entry_date)->format('Y-m-d'),
                'voucher_no' => $line->entry?->voucher_no,
                'memo' => $line->memo ?: $line->entry?->memo,
                'source' => $line->entry?->source,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $running,
            ];
        }

        return Response::json([
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name_ar ?: $account->name,
                'type' => $account->type,
            ],
            'opening_balance' => in_array($account->type, ['liability', 'equity', 'income'], true)
                ? round($openingCredit - $openingDebit, 2)
                : round($openingDebit - $openingCredit, 2),
            'rows' => $rows,
            'currency' => $currency,
        ], 200);
    }

    public function recentJournals(Request $request)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $currencyRaw = $request->get('currency');
        $chartFilter = $currencyRaw !== null && $currencyRaw !== ''
            ? $this->normalizeChartCurrencyFilter($currencyRaw)
            : null;
        // `both` / empty → no line-currency filter; otherwise `$` | `IQD`.
        $currency = ($chartFilter === null || $chartFilter === 'both')
            ? null
            : $chartFilter;
        $limit = min(max((int) $request->get('limit', 50), 1), 200);

        $entries = JournalEntry::query()
            ->with(['lines.account:id,code,name,name_ar'])
            ->where('owner_id', $ownerId)
            ->when($currency, function ($query) use ($currency) {
                $query->whereHas('lines', fn ($q) => $q->where('currency', $currency));
            })
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (JournalEntry $entry) {
                return [
                    'id' => $entry->id,
                    'voucher_no' => $entry->voucher_no,
                    'entry_date' => optional($entry->entry_date)->format('Y-m-d'),
                    'memo' => $entry->memo,
                    'source' => $entry->source,
                    'lines' => $entry->lines->map(fn (JournalLine $line) => [
                        'account' => $line->account?->name_ar ?: $line->account?->name,
                        'code' => $line->account?->code,
                        'debit' => (float) $line->debit,
                        'credit' => (float) $line->credit,
                        'currency' => $line->currency,
                    ]),
                ];
            });

        return Response::json(['entries' => $entries], 200);
    }

    /**
     * Chart-of-accounts currency filter: `$` | `IQD` | `both`.
     */
    protected function normalizeChartCurrencyFilter(mixed $currency): string
    {
        $currency = is_string($currency) ? trim($currency) : '';
        if (in_array($currency, ['both', 'all', 'multi', 'مزدوج'], true)) {
            return 'both';
        }
        if ($currency === 'IQD') {
            return 'IQD';
        }

        return '$';
    }

    /**
     * Single-currency chart filter: show currency-locked matches + dual/unrestricted (null) accounts.
     * Hide accounts locked to the opposite currency (e.g. 1110/1130 when filter is USD).
     */
    protected function accountMatchesCurrencyFilter(LedgerAccount $account, string $currencyFilter): bool
    {
        $accountCurrency = $account->currency;
        if ($accountCurrency === null || $accountCurrency === '' || $accountCurrency === 'multi') {
            return true;
        }

        return $accountCurrency === $currencyFilter;
    }

    /**
     * Line/report APIs need a concrete journal currency (`both` → `$`).
     */
    protected function normalizeReportCurrency(mixed $currency): string
    {
        $filter = $this->normalizeChartCurrencyFilter($currency);

        return $filter === 'IQD' ? 'IQD' : '$';
    }

    /**
     * @return array<string, mixed>
     */
    protected function accountPayload(LedgerAccount $account): array
    {
        $hasMovements = $account->hasMovements();

        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name_ar ?: $account->name,
            'name_ar' => $account->name_ar,
            'name_en' => $account->name,
            'type' => $account->type,
            'currency' => $account->currency,
            'parent_id' => $account->parent_id,
            'is_system' => (bool) $account->is_system,
            'is_active' => (bool) $account->is_active,
            'show_in_accounting' => (bool) $account->show_in_accounting,
            'has_movements' => $hasMovements,
            'can_edit_code' => ! $account->is_system && ! $hasMovements,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, LedgerAccount>  $accounts
     * @return array<int, int>
     */
    protected function accountDepthMap($accounts): array
    {
        $byId = $accounts->keyBy('id');
        $depths = [];

        foreach ($accounts as $account) {
            $depth = 0;
            $cursor = $account;
            $guard = 0;
            while ($cursor?->parent_id && $guard++ < 40) {
                if (! $byId->has($cursor->parent_id)) {
                    break;
                }
                $depth++;
                $cursor = $byId->get($cursor->parent_id);
            }
            $depths[$account->id] = $depth;
        }

        return $depths;
    }

    /**
     * Depth-first order so children appear under their parent within a type group.
     *
     * @param  \Illuminate\Support\Collection<int, LedgerAccount>  $accounts
     * @return \Illuminate\Support\Collection<int, LedgerAccount>
     */
    protected function orderAccountsByTree($accounts)
    {
        $byParent = $accounts->groupBy(fn (LedgerAccount $a) => $a->parent_id ?: 0);
        $ordered = collect();

        $walk = function ($parentKey) use (&$walk, $byParent, &$ordered): void {
            $children = ($byParent->get($parentKey) ?? collect())->sortBy('code')->values();
            foreach ($children as $child) {
                $ordered->push($child);
                $walk($child->id);
            }
        };

        // Roots first (parent missing or outside this type filter), then orphans under missing parents.
        $ids = $accounts->pluck('id')->all();
        $roots = $accounts
            ->filter(fn (LedgerAccount $a) => ! $a->parent_id || ! in_array((int) $a->parent_id, $ids, true))
            ->sortBy('code')
            ->values();

        foreach ($roots as $root) {
            $ordered->push($root);
            $walk($root->id);
        }

        return $ordered->unique('id')->values();
    }

    /**
     * Current «قاصة استلام دفعات الزبائن» + list of vaults for the dropdown.
     */
    public function receiptsVault(VaultService $vaults)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $current = $vaults->resolveReceiptsVault($ownerId);
        // قاصة الاستلام = نقد فقط (صندوق/بنك/خزنة) — لا نعرض مصاريف/إيرادات COA
        $options = $vaults->listForOwner($ownerId)
            ->filter(fn (Vault $v) => $v->isCashBox() && (int) ($v->legacy_user_id ?? 0) > 0)
            ->map(fn (Vault $v) => [
                'id' => (int) $v->id,
                'name' => $v->name,
                'code' => $v->code,
                'type' => $v->type,
                'legacy_user_id' => (int) $v->legacy_user_id,
                'is_main_box' => $vaults->isEssentialMainBox($v),
            ])
            ->values();

        return Response::json([
            'default_receipts_vault_id' => (int) $current->id,
            'vault' => [
                'id' => (int) $current->id,
                'name' => $current->name,
                'code' => $current->code,
                'type' => $current->type,
                'legacy_user_id' => (int) $current->legacy_user_id,
            ],
            'vaults' => $options,
        ], 200);
    }

    /**
     * Bind client payment receipts to a vault (admin only via Form Request).
     */
    public function updateReceiptsVault(UpdateReceiptsVaultRequest $request, VaultService $vaults)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $vaultId = $request->validated('default_receipts_vault_id');

        try {
            $vault = $vaults->setDefaultReceiptsVaultId(
                $ownerId,
                $vaultId !== null ? (int) $vaultId : null
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر حفظ قاصة استلام الدفعات'], 500);
        }

        return Response::json([
            'message' => 'تم ربط دفعات الزبائن بالقاصة: '.$vault->name,
            'default_receipts_vault_id' => (int) $vault->id,
            'vault' => [
                'id' => (int) $vault->id,
                'name' => $vault->name,
                'code' => $vault->code,
                'type' => $vault->type,
                'legacy_user_id' => (int) $vault->legacy_user_id,
            ],
        ], 200);
    }

    /**
     * Current «قاصة صرف المشتريات» + list of cash vaults for the dropdown.
     */
    public function purchasesVault(VaultService $vaults)
    {
        $this->authorizeLedger();

        $ownerId = (int) Auth::user()->owner_id;
        $current = $vaults->resolvePurchasesVault($ownerId);
        $options = $vaults->listForOwner($ownerId)
            ->filter(fn (Vault $v) => $v->isCashBox() && (int) ($v->legacy_user_id ?? 0) > 0)
            ->map(fn (Vault $v) => [
                'id' => (int) $v->id,
                'name' => $v->name,
                'code' => $v->code,
                'type' => $v->type,
                'legacy_user_id' => (int) $v->legacy_user_id,
                'is_main_box' => $vaults->isEssentialMainBox($v),
            ])
            ->values();

        return Response::json([
            'default_purchases_vault_id' => (int) $current->id,
            'vault' => [
                'id' => (int) $current->id,
                'name' => $current->name,
                'code' => $current->code,
                'type' => $current->type,
                'legacy_user_id' => (int) $current->legacy_user_id,
            ],
            'vaults' => $options,
        ], 200);
    }

    /**
     * Bind car purchase cost outflows to a cash vault (admin only via Form Request).
     */
    public function updatePurchasesVault(UpdatePurchasesVaultRequest $request, VaultService $vaults)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $vaultId = $request->validated('default_purchases_vault_id');

        try {
            $vault = $vaults->setDefaultPurchasesVaultId(
                $ownerId,
                $vaultId !== null ? (int) $vaultId : null
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر حفظ قاصة صرف المشتريات'], 500);
        }

        return Response::json([
            'message' => 'تم ربط صرف المشتريات بالقاصة: '.$vault->name,
            'default_purchases_vault_id' => (int) $vault->id,
            'vault' => [
                'id' => (int) $vault->id,
                'name' => $vault->name,
                'code' => $vault->code,
                'type' => $vault->type,
                'legacy_user_id' => (int) $vault->legacy_user_id,
            ],
        ], 200);
    }

    /**
     * رصيد افتتاحي مقابل رأس المال الافتتاحي (3900).
     */
    public function storeOpeningBalance(StoreOpeningBalanceRequest $request, LedgerService $ledger)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();
        $accountId = (int) $data['ledger_account_id'];
        $amount = (float) $data['amount'];
        $currency = $data['currency'] === 'IQD' ? 'IQD' : '$';
        $memo = trim((string) ($data['memo'] ?? ''));
        if ($memo === '') {
            $account = LedgerAccount::query()->where('owner_id', $ownerId)->find($accountId);
            $label = $account?->name_ar ?: $account?->name ?: (string) $accountId;
            $memo = 'رصيد افتتاحي — '.$label;
        }

        try {
            $entry = $ledger->postOpeningBalance(
                $ownerId,
                $accountId,
                $amount,
                $currency,
                $memo,
                $data['entry_date'] ?? null
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر تسجيل الرصيد الافتتاحي'], 500);
        }

        return Response::json([
            'message' => 'تم تسجيل الرصيد الافتتاحي بنجاح',
            'voucher_no' => $entry->voucher_no,
            'entry_id' => $entry->id,
        ], 201);
    }

    /**
     * قيد يدوي: حساب مدين + حساب دائن.
     */
    public function storeManualJournal(StoreManualJournalRequest $request, LedgerService $ledger)
    {
        $ownerId = (int) Auth::user()->owner_id;
        $data = $request->validated();
        $currency = $data['currency'] === 'IQD' ? 'IQD' : '$';

        try {
            $entry = $ledger->postManualJournal(
                $ownerId,
                (int) $data['debit_account_id'],
                (int) $data['credit_account_id'],
                (float) $data['amount'],
                $currency,
                trim((string) $data['memo']),
                $data['entry_date'] ?? null
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return Response::json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return Response::json(['message' => 'تعذر ترحيل القيد'], 500);
        }

        return Response::json([
            'message' => 'تم ترحيل القيد بين الحسابات بنجاح',
            'voucher_no' => $entry->voucher_no,
            'entry_id' => $entry->id,
        ], 201);
    }
}
