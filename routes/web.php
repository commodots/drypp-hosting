<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\HostingController;
use App\Http\Controllers\DomainSearchController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\User\CampaignController;
use App\Http\Controllers\User\DashboardController;
use App\Http\Controllers\User\NotificationController;
use App\Http\Controllers\User\ServiceController;
use App\Http\Controllers\User\ContactController;
use App\Http\Controllers\User\ContactGroupController;
use App\Http\Controllers\User\ReportController;
use App\Http\Controllers\User\TrackingController;
use App\Http\Controllers\User\AutomationController;
use App\Http\Controllers\User\DomainRegistrantController;
use App\Http\Controllers\User\DomainManagementController;
use App\Http\Controllers\User\HostingManagementController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Admin\PackageController as AdminPackageController;
use App\Http\Controllers\Admin\HostingAdminController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\PorkbunDiagnosticController;
use App\Http\Controllers\Admin\SmtpController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\SupportOperationsController;
use App\Http\Controllers\WebhookController;

Route::get('/', [PublicSiteController::class, 'home'])->name('home');
Route::get('/services', [PublicSiteController::class, 'services'])->name('services');
Route::get('/domains/search', [DomainSearchController::class, 'search'])->name('domains.search');
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/domains', [CartController::class, 'storeDomain'])->name('cart.domains.store');
Route::post('/cart/hosting', [CartController::class, 'storeHosting'])->name('cart.hosting.store');
Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.items.update');
Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.items.destroy');
Route::patch('/cart/currency', [CartController::class, 'currency'])->name('cart.currency');
Route::post('/webhooks/sendgrid', [WebhookController::class, 'sendgrid'])->name('webhooks.sendgrid');
Route::post('/webhooks/paystack', [WebhookController::class, 'paystack'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('webhooks.paystack');
Route::get('/checkout/callback', [CheckoutController::class, 'callback'])->middleware('throttle:10,1')->name('checkout.callback');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->name('dashboard');
    Route::get('/campaigns', [AdminCampaignController::class, 'index'])->name('campaigns.index');
    Route::post('/campaigns/{campaign}/assign', [AdminCampaignController::class, 'assignSmtp'])->name('campaigns.assign');
    Route::get('/campaigns/{campaign}/toggle', [AdminCampaignController::class, 'toggleStatus'])->name('campaigns.toggle');
    Route::resource('packages', AdminPackageController::class);
    Route::resource('smtps', SmtpController::class);
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('/payments/override/{user}', [PaymentController::class, 'override'])->name('payments.override');
    Route::get('/orders', [OperationsController::class, 'orders'])->name('orders.index');
    Route::get('/orders/{order}', [OperationsController::class, 'orderDetails'])->name('orders.show');
    Route::post('/orders/{order}/refund-requests', [SupportOperationsController::class, 'storeRefundRequest'])
        ->middleware('throttle:10,1')
        ->name('orders.refunds.store');
    Route::post('/orders/{order}/support-notes', [SupportOperationsController::class, 'storeOrderNote'])
        ->middleware('throttle:20,1')
        ->name('orders.notes.store');
    Route::get('/refunds', [OperationsController::class, 'refunds'])->name('refunds.index');
    Route::patch('/refunds/{refundRequest}', [SupportOperationsController::class, 'reviewRefundRequest'])
        ->middleware('throttle:10,1')
        ->name('refunds.review');
    Route::get('/support', [OperationsController::class, 'supportTickets'])->name('support.index');
    Route::post('/support/tickets', [SupportOperationsController::class, 'storeTicket'])
        ->middleware('throttle:10,1')
        ->name('support.tickets.store');
    Route::post('/support/tickets/{ticket}/notes', [SupportOperationsController::class, 'storeTicketNote'])
        ->middleware('throttle:20,1')
        ->name('support.tickets.notes.store');
    Route::patch('/support/tickets/{ticket}/status', [SupportOperationsController::class, 'updateTicketStatus'])
        ->middleware('throttle:20,1')
        ->name('support.tickets.status');
    Route::get('/notifications', [OperationsController::class, 'notifications'])->name('notifications.index');
    Route::post('/notifications', [SupportOperationsController::class, 'sendNotification'])
        ->middleware('throttle:10,1')
        ->name('notifications.store');
    Route::get('/activities', [OperationsController::class, 'activities'])->name('activities.index');
    Route::get('/hosting', [HostingAdminController::class, 'index'])->name('hosting.index');
    Route::get('/hosting/packages', [HostingAdminController::class, 'packages'])->name('hosting.packages');
    Route::get('/hosting/servers', [HostingAdminController::class, 'servers'])->name('hosting.servers');
    Route::get('/hosting/accounts', [OperationsController::class, 'hostingAccounts'])->name('hosting.accounts');
    Route::get('/provisioning', [OperationsController::class, 'provisioningQueue'])->name('provisioning.index');
    Route::post('/provisioning/{account}/retry', [HostingAdminController::class, 'retryProvisioning'])
        ->middleware('throttle:10,1')
        ->name('provisioning.retry');
    Route::post('/provisioning/{account}/reconcile', [HostingAdminController::class, 'reconcileProvisioning'])
        ->middleware('throttle:10,1')
        ->name('provisioning.reconcile');
    Route::post('/hosting/accounts/{account}/suspend', [HostingAdminController::class, 'suspendAccount'])
        ->middleware('throttle:5,1')
        ->name('hosting.accounts.suspend');
    Route::post('/hosting/accounts/{account}/unsuspend', [HostingAdminController::class, 'unsuspendAccount'])
        ->middleware('throttle:5,1')
        ->name('hosting.accounts.unsuspend');
    Route::get('/domain-pricing', [HostingAdminController::class, 'domainPricing'])->name('domain-pricing.index');
    Route::get('/domains', [OperationsController::class, 'domains'])->name('domains.index');
    Route::post('/domains/registrations/{registration}/reconcile', [OperationsController::class, 'reconcileDomainRegistration'])
        ->middleware('throttle:5,1')
        ->name('domains.reconcile');
    Route::get('/customers', [OperationsController::class, 'customers'])->name('customers.index');
    Route::get('/support-renewals', [OperationsController::class, 'supportAndRenewals'])->name('support-renewals.index');
    Route::post('/hosting/servers', [HostingAdminController::class, 'storeServer'])->name('hosting.servers.store');
    Route::patch('/hosting/servers/{server}', [HostingAdminController::class, 'updateServer'])->name('hosting.servers.update');
    Route::patch('/hosting/servers/{server}/toggle', [HostingAdminController::class, 'toggleServer'])->name('hosting.servers.toggle');
    Route::post('/hosting/packages', [HostingAdminController::class, 'storePackage'])->name('hosting.packages.store');
    Route::patch('/hosting/packages/{hostingPackage}', [HostingAdminController::class, 'updatePackage'])->name('hosting.packages.update');
    Route::patch('/hosting/packages/{hostingPackage}/toggle', [HostingAdminController::class, 'togglePackage'])->name('hosting.packages.toggle');
    Route::patch('/hosting/packages/{hostingPackage}/whm-mapping', [HostingAdminController::class, 'updateWhmMapping'])->name('hosting.packages.whm-mapping');
    Route::post('/hosting/domain-pricing', [HostingAdminController::class, 'storeDomainPricing'])->name('hosting.domain-pricing.store');
    Route::post('/porkbun/diagnostic', PorkbunDiagnosticController::class)->middleware('throttle:5,1')->name('porkbun.diagnostic');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/settings', [ProfileController::class, 'edit'])->name('settings.index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/my-services', [ServiceController::class, 'index'])->name('my-services.index');
    Route::get('/my-services/{service}/manage-domain', [DomainManagementController::class, 'show'])
        ->name('my-services.domains.show');
    Route::post('/my-services/{service}/renew-domain', [DomainManagementController::class, 'renew'])
        ->middleware('throttle:10,1')
        ->name('my-services.domains.renew');
    Route::post('/my-services/{service}/dns', [DomainManagementController::class, 'createDnsRecord'])
        ->middleware('throttle:20,1')
        ->name('my-services.domains.dns.store');
    Route::post('/my-services/{service}/dns/{recordId}', [DomainManagementController::class, 'updateDnsRecord'])
        ->middleware('throttle:20,1')
        ->name('my-services.domains.dns.update');
    Route::delete('/my-services/{service}/dns/{recordId}', [DomainManagementController::class, 'deleteDnsRecord'])
        ->middleware('throttle:20,1')
        ->name('my-services.domains.dns.delete');
    Route::put('/my-services/{service}/nameservers', [DomainManagementController::class, 'updateNameservers'])
        ->middleware('throttle:10,1')
        ->name('my-services.domains.nameservers.update');
    Route::get('/my-services/{service}/manage-hosting', [HostingManagementController::class, 'show'])
        ->middleware('throttle:30,1')
        ->name('my-services.hosting.show');
    Route::post('/my-services/{service}/manage-hosting/cpanel/{feature}', [HostingManagementController::class, 'sso'])
        ->middleware('throttle:8,1')
        ->name('my-services.hosting.sso');
    Route::get('/my-services/{service}/domain-registrant', [DomainRegistrantController::class, 'edit'])
        ->name('my-services.domain-registrant.edit');
    Route::post('/my-services/{service}/domain-registrant', [DomainRegistrantController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('my-services.domain-registrant.store');
    Route::get('/hosting', [HostingController::class, 'index'])->name('hosting.index');
    Route::post('/hosting/packages/{hostingPackage}/order', [HostingController::class, 'order'])->name('hosting.order');
    Route::get('/checkout/start', [CheckoutController::class, 'start'])->name('checkout.start');
    Route::post('/cart/checkout', [CartController::class, 'checkout'])->name('cart.checkout');
    Route::get('/checkout/{order}', [CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/checkout/{order}/pay', [CheckoutController::class, 'pay'])->name('checkout.pay');

    Route::post('/campaigns/step-two', [CampaignController::class, 'stepTwo'])->name('campaigns.stepTwo');
    Route::post('/campaigns/step-three', [CampaignController::class, 'stepThree'])->name('campaigns.stepThree');
    Route::get('/campaigns/step-two', fn () => redirect()->route('campaigns.create'));
    Route::get('/campaigns/step-three', fn () => redirect()->route('campaigns.create'));
    Route::resource('campaigns', CampaignController::class)->only(['index','create','store','show','edit','update','destroy']);
    Route::post('campaigns/{campaign}/send', [CampaignController::class, 'send'])->name('campaigns.send');
    Route::post('/automation/{automation}/steps', [AutomationController::class, 'addStep'])->name('automation.addStep');
    Route::put('/automation/steps/{step}', [AutomationController::class, 'updateStep'])->name('automation.updateStep');
    Route::delete('/automation/steps/{step}', [AutomationController::class, 'destroyStep'])->name('automation.destroyStep');
    Route::resource('automation', AutomationController::class);
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('/reports/toggle', [ReportController::class, 'toggleAutoReport'])->name('reports.toggle');
    Route::get('/reports/export/{campaign}', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/leads', fn () => view('leads.index'))->name('leads.index');
    Route::get('/billing', fn () => view('user.billing.index'))->name('billing.index');
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
    Route::post('/contacts/import', [ContactController::class, 'import'])->name('contacts.import');
    Route::resource('groups', ContactGroupController::class);
    Route::get('/track/open/{uuid}', [TrackingController::class, 'open'])->name('track.open');
    Route::get('/track/click/{id}', [TrackingController::class, 'click'])->name('track.click');
});

require __DIR__.'/auth.php';
