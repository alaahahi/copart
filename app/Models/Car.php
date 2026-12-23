<?php

namespace App\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Car extends Model
{
    use HasFactory, SoftDeletes;
    protected $table = 'car';
    protected $fillable = [
        'id',
        'no',
        'user_id',
        'created_at',
        'updated_at',
        'note',
        'client_id',
        'results',
        'car_type',
        'vin',
        'vinstack_vehicle_id',
        'car_number',
        'image',
        'auction_id',
        'shipping_route_id',
        'dinar',
        'dolar_price',
        'dolar_custom',
        'checkout',
        'shipping_dolar',
        'coc_dolar',
        'total',
        'paid',
        'payment_allocations',
        'profit',
        'date',
        'car_color',
        'year',
        'commission',
        'purchase_commission',
        'expenses',
        'erbil_clearance',
        'erbil_transfer',
        'erbil_border_repair',
        'erbil_customs',
        'dinar_s',
        'dolar_price_s',
        'dolar_custom_s',
        'checkout_s',
        'shipping_dolar_s',
        'coc_dolar_s',
        'total_s',
        'discount',
        'damage_compensation',
        'expenses_s',
        'commission_s',
        'sales_commission',
        'erbil_clearance_s',
        'erbil_transfer_s',
        'erbil_border_repair_s',
        'erbil_customs_s',
        'is_exit',
        'owner_id',
        'contract_id',
        'year_date',
        'car_have_expenses'
    ];


    protected $casts = [
        'dinar' => 'integer',
        'dolar_price' => 'integer',
        'dolar_custom' => 'integer',
        'checkout' => 'integer',
        'shipping_dolar' => 'integer',
        'coc_dolar' => 'integer',
        'total' => 'integer',
        'paid' => 'integer',
        'payment_allocations' => 'array',
        'profit' => 'integer',
        'discount' => 'integer',
        'damage_compensation' => 'integer',
        'expenses_s' => 'integer',
        'commission_s' => 'integer',
        'purchase_commission' => 'integer',
        'sales_commission' => 'integer',
        'erbil_clearance' => 'integer',
        'erbil_transfer' => 'integer',
        'erbil_border_repair' => 'integer',
        'erbil_customs' => 'integer',
        'erbil_clearance_s' => 'integer',
        'erbil_transfer_s' => 'integer',
        'erbil_border_repair_s' => 'integer',
        'erbil_customs_s' => 'integer',
        'is_exit' => 'integer',
        'contract_id' => 'integer',
        'year_date' => 'integer',
        'car_have_expenses' => 'integer',
        'deleted_at' => 'datetime',
    ];
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
    public function carmodel()
    {
        return $this->belongsTo(CarModel::class,'model_id');
    }
    public function name()
    {
        return $this->belongsTo(Name::class);
    }
    public function color()
    {
        return $this->belongsTo(Color::class);
    }
    /** المزاد (auction house) this car was purchased from, e.g. Copart/IAAI/Manheim. */
    public function auction()
    {
        return $this->belongsTo(Auction::class, 'auction_id');
    }

    /** طريق الشحن (shipping route/method) selected for this car. */
    public function shippingRoute()
    {
        return $this->belongsTo(ShippingRoute::class, 'shipping_route_id');
    }

    public function Client()
    {
        return $this->belongsTo(User::class, 'client_id');
    }
    public function transactions()
    {
        return $this->morphMany(Transactions::class, 'morphed');
    }
    public function CarImages()
    {
        return $this->hasMany(CarImages::class, 'car_id');
    }
    protected $appends = ['image_url'];

    /**
     * Get Added Image Attribute URL.
     *
     * @return string|null
     */
    public function getImageUrlAttribute(): array
    {

        $images = json_decode($this->image);

        if (!is_array($images)) {
            return [];
        }
    
        $imageUrls = [];
    
        foreach ($images as $image) {
            $imageUrl = url('') . "/storage/car/" . $image;
            if (Str::contains($imageUrl, '/car/car/')) {
                $imageUrl = str_replace('/car/car/', '/car/', $imageUrl);
            }
            
            $imageUrls[] = $imageUrl;
        }
    
        return $imageUrls;
    }

    public function carexpenses()
    {
        return $this->hasMany(CarExpenses::class, 'car_id', 'id');
    }

    public function getSumAmountDollarAttribute()
    {
        // Calculate and return the sum of amountDollar for all related expenses
        return $this->carexpenses->sum('amountDollar');
    }

    public function getSumAmountDinarAttribute()
    {
        // Calculate and return the sum of amountDinar for all related expenses
        return $this->carexpenses->sum('amountDinar');
    }

    /** Sum of the 5 نقل اربيل breakdown fields (without legacy Erbil expenses / commission). */
    public static function erbilTransferSubtotal($data, bool $sales = false): int
    {
        $suffix = $sales ? '_s' : '';

        return (int) ($data["expenses{$suffix}"] ?? 0)
            + (int) ($data["erbil_clearance{$suffix}"] ?? 0)
            + (int) ($data["erbil_transfer{$suffix}"] ?? 0)
            + (int) ($data["erbil_border_repair{$suffix}"] ?? 0)
            + (int) ($data["erbil_customs{$suffix}"] ?? 0);
    }

    /** Full نقل اربيل total, legacy Erbil expenses and standalone commission. */
    public static function erbilTransferTotal($data, bool $sales = false): int
    {
        $suffix = $sales ? '_s' : '';

        return self::erbilTransferSubtotal($data, $sales)
            + (int) ($data["commission{$suffix}"] ?? 0)
            + (int) ($data[$sales ? 'sales_commission' : 'purchase_commission'] ?? 0);
    }

    /** Sale total (total_s) from the *_s fields. The only place this formula lives. */
    public static function salesTotal($data): float
    {
        return self::componentsTotal($data, true);
    }

    /** Purchase total (total) from the purchase fields. */
    public static function purchaseTotal($data): float
    {
        return self::componentsTotal($data, false);
    }

    private static function componentsTotal($data, bool $sales): float
    {
        $suffix = $sales ? '_s' : '';

        $price = (float) ($data["dolar_price{$suffix}"] ?? 0);
        if ($price == 0) {
            $price = 1;
        } elseif ($price > 9999) {
            $price = $price / 100;
        }

        // erbilTransferTotal already includes commission and sales/purchase_commission.
        return (float) ($data["checkout{$suffix}"] ?? 0)
            + (float) ($data["shipping_dolar{$suffix}"] ?? 0)
            + (float) ($data["coc_dolar{$suffix}"] ?? 0)
            + (int) ((float) ($data["dinar{$suffix}"] ?? 0) / $price)
            + self::erbilTransferTotal($data, $sales);
    }

    /**
     * Per-client USD balance from ledger AR only (wallets table removed).
     * Correlated on outer users.id — same SQL as LedgerService::clientBalanceSqlSubquery.
     */
    public static function clientRemainingBalanceSqlSubquery(int $ownerId): \Closure
    {
        return \App\Services\LedgerService::clientBalanceSqlSubquery($ownerId, '$');
    }

    /**
     * Base per-client remaining query (ledger AR balance).
     * Does not filter by balance — callers wrap / filter as needed.
     */
    public static function clientsRemainingBaseQuery(int $ownerId, int $clientTypeId): \Illuminate\Database\Query\Builder
    {
        $query = \Illuminate\Support\Facades\DB::table('users')
            ->select('users.id', 'users.name', 'users.phone', 'users.created_at', 'users.show_in_dashboard')
            ->selectSub(self::clientRemainingBalanceSqlSubquery($ownerId), 'balance')
            ->where('users.owner_id', $ownerId)
            ->where('users.type_id', $clientTypeId)
            ->whereNull('users.deleted_at');

        // Debt KPIs / merchant lists must never treat commission/system vaults as traders.
        \App\Services\SystemWalletService::scopeExcludeSystemVaults($query);

        return $query;
    }

    /**
     * Filter a query that already selects a `balance` alias.
     * Uses a subquery wrap — SQLite rejects HAVING on non-aggregate queries,
     * and MySQL ONLY_FULL_GROUP_BY is equally fragile with HAVING alone.
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @param  'gt'|'lt'|'neq'  $mode  gt = debts (balance > 0), lt = prepaid credit (balance < 0), neq = either
     */
    public static function filterClientsByBalance(
        \Illuminate\Database\Query\Builder $query,
        string $mode = 'gt'
    ): \Illuminate\Database\Query\Builder {
        $wrapped = \Illuminate\Support\Facades\DB::query()
            ->fromSub($query->clone()->reorder(), 'client_rows');

        if ($mode === 'neq') {
            $wrapped->where('balance', '!=', 0);
        } elseif ($mode === 'lt') {
            $wrapped->where('balance', '<', 0);
        } else {
            $wrapped->where('balance', '>', 0);
        }

        // Debts: highest owed first. Credits: most prepaid (most negative) first.
        return $mode === 'lt'
            ? $wrapped->orderBy('balance')
            : $wrapped->orderByDesc('balance');
    }

    /** Clients with remaining debt (balance > 0), same source as the KPI sum. */
    public static function clientsWithDebt(int $ownerId, int $clientTypeId, bool $excludeZero = false)
    {
        return self::filterClientsByBalance(
            self::clientsRemainingBaseQuery($ownerId, $clientTypeId),
            $excludeZero ? 'neq' : 'gt'
        )->get();
    }

    /**
     * Clients with prepaid / undistributed credit (ledger AR balance < 0).
     * Same source as debts — company owes the trader unused payments.
     */
    public static function clientsWithCredit(int $ownerId, int $clientTypeId)
    {
        return self::filterClientsByBalance(
            self::clientsRemainingBaseQuery($ownerId, $clientTypeId),
            'lt'
        )->get();
    }

    /**
     * One aggregated query split into debts (balance > 0) and credits (balance < 0).
     *
     * @return array{debts: \Illuminate\Support\Collection, credits: \Illuminate\Support\Collection}
     */
    public static function partitionClientsByBalance(int $ownerId, int $clientTypeId): array
    {
        $rows = self::filterClientsByBalance(
            self::clientsRemainingBaseQuery($ownerId, $clientTypeId),
            'neq'
        )->get();

        $debts = $rows
            ->filter(fn ($row) => (float) $row->balance > 0)
            ->sortByDesc(fn ($row) => (float) $row->balance)
            ->values();

        $credits = $rows
            ->filter(fn ($row) => (float) $row->balance < 0)
            ->sortBy(fn ($row) => (float) $row->balance)
            ->values();

        return ['debts' => $debts, 'credits' => $credits];
    }

    /** Sum of ledger AR balances across all clients of a tenant. */
    public static function sumClientsRemaining(int $ownerId, int $clientTypeId): float
    {
        $total = \Illuminate\Support\Facades\DB::query()
            ->fromSub(self::clientsRemainingBaseQuery($ownerId, $clientTypeId), 'x')
            ->sum('balance');

        return round((float) $total, 2);
    }

}
