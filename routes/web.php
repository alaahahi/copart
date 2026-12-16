<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\UserController;
use App\Http\Controllers\FormRegistrationController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\TransfersController;
use App\Http\Controllers\CarConfigController;
use App\Http\Controllers\AnnualController;
use App\Http\Controllers\CarExpensesController;
use App\Http\Controllers\CompanyTreasuryController;
use App\Http\Controllers\NejumPaymentController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\SyncMonitorController;
use App\Http\Controllers\LegacyCutoverController;
use App\Http\Controllers\SystemConfigController;
use App\Http\Controllers\Settings\UserManagementController;
use App\Http\Controllers\QaE2eController;
use App\Http\Controllers\VaultController;

use App\Services\SystemConfigService;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/test-voucher', function () {
    $txn = \App\Models\Transactions::find(2);
    $config = \App\Models\SystemConfig::resolved();
    $data = \App\Support\VoucherPrint::dataFromTransaction($txn, null, 'receipt');
    $data['isCarPayment'] = true;
    $data['lot'] = '12345678';
    $data['vin'] = '1HGCM82633A123456';
    $data['paidUp'] = 500;
    $data['rest'] = 1200;
    $data['description'] = 'ملاحظة تجريبية - اختبار الوصل';
    return view('receiptVoucherMkl', array_merge($data, ['config' => $config->toArray()]));
});

Route::resource('/users', UserController::class)->middleware(['auth', 'verified']);

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'config' => app(SystemConfigService::class)->current(),
        'canLogin' => Route::has('login'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::group(['middleware' => ['auth','verified']], function () {
    Route::get('/dashboard', function () {return Inertia::render('Dashboard');})->middleware(['auth', 'verified'])->name('dashboard');

    Route::get('dashboard',[DashboardController::class,'index'])->middleware(['auth', 'verified'])->name('dashboard');
    Route::get('sales',[DashboardController::class,'sales'])->name('sales');
    Route::get('purchases',[DashboardController::class,'purchases'])->name('purchases');

    Route::get('accounting',[AccountingController::class,'index'])->name('accounting');

    
    Route::get('getIndex',[UserController::class, 'getIndex'])->name("getIndex");
    Route::get('ban/{id}',[UserController::class, 'ban'])->name("ban");
    Route::get('sentToCourt/{id}',[FormRegistrationController::class, 'sentToCourt'])->name("sentToCourt");
    Route::get('clients',[UserController::class, 'clients'])->name('clients');
    Route::get('vaults',[VaultController::class, 'page'])->name('vaults');
    Route::get('expense-account',[LedgerController::class, 'expenseAccountPage'])->name('expenseAccount');
    Route::get('showClients/{id}',[UserController::class, 'showClients'])->name('showClients');

    
    Route::get('getIndexClients',[UserController::class, 'getIndexClients'])->name("getIndexClients");
    Route::get('getIndexClientsSearch',[UserController::class, 'getIndexClients'])->name("getIndexClientsSearch");

    

    Route::post('formRegistration',[FormRegistrationController::class, 'store'])->name('formRegistration');
    
    Route::post('formRegistrationstoreEdit/{id}',[FormRegistrationController::class, 'storeEdit'])->name('formRegistrationstoreEdit');
    
    
    Route::get('formRegistration',[FormRegistrationController::class, 'index'])->name('formRegistration');
    
    Route::get('formRegistrationEdit/{id}',[FormRegistrationController::class, 'formRegistrationEdit'])->name('formRegistrationEdit');
    
    
    Route::get('FormRegistrationSaved',[FormRegistrationController::class, 'saved'])->name('FormRegistrationSaved');
    Route::get('FormRegistrationCourt',[FormRegistrationController::class, 'court'])->name('FormRegistrationCourt');
    Route::get('FormRegistrationCompleted',[FormRegistrationController::class, 'completed'])->name('FormRegistrationCompleted');

    
    Route::get('getIndexFormRegistration',[FormRegistrationController::class, 'getIndex'])->name("getIndexFormRegistration");
    Route::get('getIndexFormRegistrationSaved',[FormRegistrationController::class, 'getIndexSaved'])->name("getIndexFormRegistrationSaved");
    Route::get('getIndexFormRegistrationCourt',[FormRegistrationController::class, 'getIndexCourt'])->name("getIndexFormRegistrationCourt");
    Route::get('getIndexFormRegistrationCompleted',[FormRegistrationController::class, 'getIndexCompleted'])->name("getIndexFormRegistrationCompleted");
    
    
    Route::get('labResults/{id}',[FormRegistrationController::class, 'labResults'])->name('labResults');
    Route::get('labResultsEdit/{id}',[FormRegistrationController::class, 'labResultsEdit'])->name('labResultsEdit');
    
    
    
    Route::get('doctorResults/{id}',[FormRegistrationController::class, 'doctorResults'])->name('doctorResults');
    Route::get('doctorResultsEdit/{id}',[FormRegistrationController::class, 'doctorResultsEdit'])->name('doctorResultsEdit');
    
    Route::post('results',[ResultsController::class, 'store'])->name('results');
    Route::post('resultsEdit/{id}',[ResultsController::class, 'storeEdit'])->name('resultsEdit');
    Route::post('resultsDoctor',[ResultsController::class, 'storeDoctor'])->name('resultsDoctor');
    Route::post('resultsDoctorEdit/{id}',[ResultsController::class, 'storeDoctorEdit'])->name('resultsDoctorEdit');
    Route::get('document/{id}', [FormRegistrationController::class, 'document'])->name('document');
    Route::get('show/{id}', [FormRegistrationController::class, 'showfile'])->name('show');
    
    
    Route::get('/livesearch', [FormRegistrationController::class, 'getProfiles'])->name('livesearch');
    Route::get('/livesearchSaved', [FormRegistrationController::class, 'getProfilesSaved'])->name('livesearchSaved');
    Route::get('/livesearchCompleted', [FormRegistrationController::class, 'getProfilesCompleted'])->name('livesearchCompleted');

    
    
    Route::get('/addUserCard/{card_id}/{card}/{user_id}', [UserController::class, 'addUserCard'])->name('addUserCard');
    
    Route::get('/receiveCard', [AccountingController::class, 'receiveCard'])->name('receiveCard');
    Route::get('/paySelse/{id}', [AccountingController::class, 'paySelse'])->name('paySelse');
    Route::get('addTransfers',[TransfersController::class, 'addTransfers'])->name('addTransfers');
    Route::get('transfers',[TransfersController::class, 'index'])->name('transfers');
    Route::get('getIndexAccountsSelas',[TransfersController::class, 'getIndexAccountsSelas'])->name('getIndexAccountsSelas');
    Route::get('carConfig',[CarConfigController::class, 'index'])->name('carConfig');
    Route::get('addCompany',[CarConfigController::class, 'create'])->name('addCompany');
    Route::post('addCompany',[CarConfigController::class, 'store']);
    Route::get('addName',[CarConfigController::class, 'storeName'])->name('addName');
    Route::get('addCarModel',[CarConfigController::class, 'storeCarModel'])->name('addCarModel');
    Route::get('addColor',[CarConfigController::class, 'storeColor'])->name('addColor');
    Route::get('addCar',[DashboardController::class, 'addCar'])->name('addCar');
    Route::get('payCar',[DashboardController::class, 'payCar'])->name('payCar');
    Route::get('getIndexCar',[DashboardController::class, 'getIndexCar'])->name('getIndexCar');
    Route::get('getIndexCarSearch',[DashboardController::class, 'getIndexCarSearch'])->name('getIndexCarSearch');

    Route::get('addPaymentCar',[DashboardController::class, 'addPaymentCar'])->name('addPaymentCar');

    
    Route::get('addToBox',[DashboardController::class, 'addToBox'])->name('addToBox');
    Route::get('withDrawFromBox',[DashboardController::class, 'withDrawFromBox'])->name('withDrawFromBox');


    
    
    Route::get('getIndexCompany',[CarConfigController::class, 'getIndex'])->name('getIndexCompany');
    Route::get('getIndexName',[CarConfigController::class, 'getIndexName'])->name('getIndexName');
    Route::get('getIndexModel',[CarConfigController::class, 'getIndexModel'])->name('getIndexModel');
    Route::get('getIndexColor',[CarConfigController::class, 'getIndexColor'])->name('getIndexColor');
    
    Route::get('companyEdit/{id}',[CarConfigController::class, 'companyEdit'])->name('companyEdit');
    Route::get('delCompany/{id}',[CarConfigController::class, 'companyDel'])->name('delCompany');
    Route::get('delName/{id}',[CarConfigController::class, 'delName'])->name('delName');
    Route::get('delModel/{id}',[CarConfigController::class, 'delModel'])->name('delModel');
    Route::get('delColor/{id}',[CarConfigController::class, 'delColor'])->name('delColor');
    Route::get('companyStoreEdit',[CarConfigController::class, 'index'])->name('companyStoreEdit');
    Route::post('companyStoreEdit',[CarConfigController::class, 'storeEdit'])->name('companyStoreEdit');


    Route::get('car_expenses',[CarExpensesController::class, 'index'])->name('car_expenses');
    Route::get('company_treasury',[CompanyTreasuryController::class, 'index'])->name('company_treasury');
    Route::get('company_treasury/print',[CompanyTreasuryController::class, 'printReport'])->name('company_treasury_print');
    Route::middleware('nejum.payments')->group(function () {
        Route::get('nejum-payments', [NejumPaymentController::class, 'index'])->name('nejum-payments');
    });
    Route::get('ledger',[LedgerController::class, 'index'])->name('ledger');
    Route::get('analytics',[AnalyticsController::class, 'index'])->name('analytics');
    Route::get('settings',[SystemConfigController::class, 'index'])->name('settings');
    Route::get('settings/receipt-preview',[SystemConfigController::class, 'previewReceipt'])->name('settings.receipt_preview');
    Route::post('settings',[SystemConfigController::class, 'update'])->name('settings.update');

    Route::middleware('admin')->prefix('settings')->name('settings.')->group(function () {
        Route::get('users', [UserManagementController::class, 'index'])->name('users');
        Route::post('users', [UserManagementController::class, 'store'])->name('users.store');
        Route::put('users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::put('users/{user}/password', [UserManagementController::class, 'resetPassword'])->name('users.password');
        Route::delete('users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');
        Route::post('reset', [SystemConfigController::class, 'reset'])->name('reset');
    });
    Route::get('settings/database-insights', [SystemConfigController::class, 'databaseInsights'])->name('settings.db.insights');
    Route::post('settings/database-vacuum', [SystemConfigController::class, 'vacuumDatabase'])->name('settings.db.vacuum');
    Route::post('whatsapp/debt-notice',[SystemConfigController::class, 'queueDebtNotice'])->name('whatsapp.debt_notice');
    Route::get('sync-monitor', function () {
        return Inertia::render('SyncMonitor');
    })->name('sync-monitor');

    Route::get('vinstack-imports', [\App\Http\Controllers\VinstackImportApprovalController::class, 'page'])
        ->name('vinstack-imports');

    Route::middleware('admin')->prefix('ops')->name('ops.')->group(function () {
        Route::get('legacy-cutover', [LegacyCutoverController::class, 'index'])->name('legacy-cutover');
        Route::get('legacy-cutover/status', [LegacyCutoverController::class, 'status'])->name('legacy-cutover.status');
        Route::post('legacy-cutover/import', [LegacyCutoverController::class, 'importDump'])->name('legacy-cutover.import');
        Route::post('legacy-cutover/cutover', [LegacyCutoverController::class, 'cutover'])->name('legacy-cutover.cutover');
        Route::post('legacy-cutover/integrity', [LegacyCutoverController::class, 'integrity'])->name('legacy-cutover.integrity');
    });

    Route::get('dubai',[TransfersController::class, 'dubai'])->name('dubai');
    Route::get('iran',[TransfersController::class, 'iran'])->name('iran');
    Route::get('border',[TransfersController::class, 'border'])->name('border');
    Route::get('coc',[TransfersController::class, 'coc'])->name('coc');
    Route::get('howler',[TransfersController::class, 'howler'])->name('howler');
    Route::get('getIndexAccounting',[AccountingController::class, 'getIndexAccounting'])->name("getIndexAccounting");

    Route::get('annual_information',[AnnualController::class, 'index'])->name('annual_information');

    Route::get('wallet',[AccountingController::class, 'wallet'])->name("wallet");

    Route::middleware(['qa.e2e', 'admin'])->prefix('qa')->group(function () {
        Route::get('e2e', [QaE2eController::class, 'index'])->name('qa.e2e');
        Route::get('e2e/last', [QaE2eController::class, 'last'])->name('qa.e2e.last');
        Route::post('e2e/run', [QaE2eController::class, 'run'])->name('qa.e2e.run');
    });
 });



require __DIR__.'/auth.php';
