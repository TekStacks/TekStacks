<?php

use App\Accounts\AccountState;
use App\Accounts\AccountStatus;
use App\Branding\CompanyLogo;
use App\Http\Controllers\Assets\LabelController;
use App\Http\Controllers\Assets\LabelPreviewController;
use App\Http\Controllers\Assets\LookupController;
use App\Http\Controllers\Assets\QrCodeController;
use App\Http\Controllers\Assets\StatusTagController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\Auth\RedeemLoginTicket;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SecondStepController as CompanySecondStep;
use App\Http\Controllers\Auth\SecureAccountController;
use App\Http\Controllers\Auth\SignInController as CompanySignIn;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\ChunkedUploadController;
use App\Http\Controllers\CompanyLogoController;
use App\Http\Controllers\ConfirmEmailChangeController;
use App\Http\Controllers\CsrfTokenController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\DeviceImageController;
use App\Http\Controllers\DocAttachmentController;
use App\Http\Controllers\DocumentUploadController;
use App\Http\Controllers\FileDownloadController;
use App\Http\Controllers\FileImageController;
use App\Http\Controllers\HelpRedirectController;
use App\Http\Controllers\Maps\MapProxyController;
use App\Http\Controllers\Network\CircuitMapDataController;
use App\Http\Controllers\OpenRecordController;
use App\Http\Controllers\PhoneHandOffController;
use App\Http\Controllers\RackExportController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\Settings\DataExportDownloadController;
use App\Http\Controllers\SharedFileController;
use App\Http\Controllers\SwitchOrganization;
use App\Http\Controllers\VerifyEmailController;
use App\Http\Controllers\Webhooks\SesWebhookController;
use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsureUserBelongsToTenant;
use App\Http\Middleware\ResolveTenant;
use App\Http\TrackingMiddleware;
use App\Livewire\AcceptInvitation;
use App\Livewire\Assets\AssetForm;
use App\Livewire\Assets\AssetIndex;
use App\Livewire\Assets\AssetShow;
use App\Livewire\Assets\CustomFieldIndex;
use App\Livewire\Assets\TagSeriesIndex;
use App\Livewire\Assets\UnreturnedIndex;
use App\Livewire\Assets\WarrantyContractIndex;
use App\Livewire\Audit\ActivityIndex;
use App\Livewire\Catalog\DeviceModelIndex;
use App\Livewire\Changes\ChangeEditor;
use App\Livewire\Changes\ChangeIndex;
use App\Livewire\Changes\ChangeShow;
use App\Livewire\Checklists\ChecklistIndex;
use App\Livewire\Checklists\ChecklistShow;
use App\Livewire\Configure\CatalogIndex;
use App\Livewire\Configure\ChecklistTemplateIndex;
use App\Livewire\Configure\LabelTemplateIndex;
use App\Livewire\Configure\OrganizationListIndex;
use App\Livewire\Configure\StatusIndex;
use App\Livewire\Configure\VendorIndex;
use App\Livewire\Docs\DocEditor;
use App\Livewire\Docs\DocHistory;
use App\Livewire\Docs\DocIndex;
use App\Livewire\Docs\DocShow;
use App\Livewire\Docs\DocumentUpload;
use App\Livewire\Employees\EmployeeIndex;
use App\Livewire\Employees\EmployeeShow;
use App\Livewire\Files\FileEditor;
use App\Livewire\Files\FileIndex;
use App\Livewire\Files\FileShow;
use App\Livewire\Imports\IncomingUpdates;
use App\Livewire\Imports\ReviewChanges;
use App\Livewire\Imports\ReviewImport;
use App\Livewire\Inbox\InboxPage;
use App\Livewire\Licenses\SoftwareIndex;
use App\Livewire\Licenses\SoftwareShow;
use App\Livewire\Links\LinkIndex;
use App\Livewire\Locations\LocationShow;
use App\Livewire\Network\CircuitIndex;
use App\Livewire\Network\CircuitMapPage;
use App\Livewire\Network\CircuitShow;
use App\Livewire\Network\ClusterIndex;
use App\Livewire\Network\ClusterShow;
use App\Livewire\Network\PortMap;
use App\Livewire\Network\PrivateNetworkIndex;
use App\Livewire\Network\RackIndex;
use App\Livewire\Network\RackShow;
use App\Livewire\Network\RackWalkthrough;
use App\Livewire\Network\RoomIndex;
use App\Livewire\Network\RoomShow;
use App\Livewire\Network\SubnetIndex;
use App\Livewire\Network\SubnetShow;
use App\Livewire\Network\VirtualMachineIndex;
use App\Livewire\Network\VirtualMachineShow;
use App\Livewire\Network\VlanIndex;
use App\Livewire\Notifications\NotificationIndex;
use App\Livewire\Renewals\RenewalsCalendar;
use App\Livewire\Resources\DnsReport;
use App\Livewire\Resources\IpLookup;
use App\Livewire\Resources\LookupHistory;
use App\Livewire\Resources\MailCheck;
use App\Livewire\Resources\Whois;
use App\Livewire\Roles;
use App\Livewire\Security\CompanySecurity;
use App\Livewire\Services\ServiceIndex;
use App\Livewire\Services\ServiceShow;
use App\Livewire\Settings\ApiTokens;
use App\Livewire\Settings\BackupSettings;
use App\Livewire\Settings\DataExportPage;
use App\Livewire\Settings\IpLocationSettings;
use App\Livewire\Settings\MailSettings;
use App\Livewire\Settings\Packages as SettingsPackages;
use App\Livewire\Settings\SignInSettings;
use App\Livewire\Settings\SourceSettings;
use App\Livewire\Settings\StorageSettings;
use App\Livewire\Settings\TenantSettings;
use App\Livewire\Settings\UpdateSettings;
use App\Livewire\Settings\VaultSettings;
use App\Livewire\Users;
use App\Livewire\Vault\VaultIndex;
use App\Livewire\Vendors\VendorShow;
use App\Models\Asset;
use App\Models\Employee;
use App\Tenancy\CentralRoutes;
use App\Tenancy\Tenancy;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;
use Laravel\Fortify\Http\Controllers\EmailVerificationPromptController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

/*
| Central routes match their host exactly and are registered first, so a tenant host never reaches them. Every other
| host falls through to the tenant group, where ResolveTenant either finds a tenant or 404s.
*/

Route::get('/session/token', CsrfTokenController::class)->middleware('throttle:csrf-token')->name('session.token');

Route::get('/robots.txt', RobotsController::class)->name('robots');

Route::get('/help/{path?}', HelpRedirectController::class)->where('path', HelpRedirectController::PATH)->name('help');

app(CentralRoutes::class)->app(function () {
    Route::post('/webhooks/ses/{secret}', SesWebhookController::class)->name('webhooks.ses');
});

Route::middleware(ResolveTenant::class)->group(function () {
    Route::get('/email/confirm/{token}', [ConfirmEmailChangeController::class, 'show'])->middleware('throttle:20,1')->name('email.confirm');
    Route::post('/email/confirm/{token}', [ConfirmEmailChangeController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/login/oidc/callback', [OidcController::class, 'callback'])->middleware(['throttle:30,1', 'session.generation:web'])->name('login.oidc.callback');

    Route::middleware('guest')->group(function () {
        Route::get('/login', [CompanySignIn::class, 'create'])->name('login');
        Route::post('/login', [CompanySignIn::class, 'store']);
        Route::get('/login/verify', [CompanySecondStep::class, 'show'])->name('login.verify');
        Route::post('/login/verify', [CompanySecondStep::class, 'store']);
        Route::post('/login/verify/resend', [CompanySecondStep::class, 'resend'])->name('login.verify.resend');
        Route::get('/login/passkey/options', [CompanySignIn::class, 'passkeyOptions'])->middleware('throttle:passkey-sign-in')->name('login.passkey.options');
        Route::post('/login/passkey', [CompanySignIn::class, 'passkey'])->middleware('throttle:passkey-sign-in')->name('login.passkey');
        Route::get('/login/ticket', RedeemLoginTicket::class)->name('login.ticket');
        Route::get('/login/oidc', [OidcController::class, 'start'])->middleware('throttle:30,1')->name('login.oidc');
        Route::get('/demo', [DemoController::class, 'start'])->middleware('throttle:20,1')->name('demo.start');
        Route::get('/invitation/{token}', AcceptInvitation::class)->name('invitation.accept');

        Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('/forgot-password', ForgotPasswordController::class)->middleware('throttle:forgot-password')->name('password.email');
        Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
        Route::post('/reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.update');
    });

    // No sign in: the token is the key.
    Route::get('/secure-account/{token}', [SecureAccountController::class, 'show'])->middleware('throttle:30,1')->name('account.secure');
    Route::post('/secure-account/{token}', [SecureAccountController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/branding/logo', CompanyLogoController::class)->name('branding.logo');
    Route::get('/branding/logo/{slot}', CompanyLogoController::class)->whereIn('slot', array_keys(CompanyLogo::SLOTS))->name('branding.logo.slot');

    // No sign in: the token is the key.
    Route::get('/calendar/{token}.ics', CalendarFeedController::class)->middleware('throttle:60,1')->name('calendar.feed');

    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/q/{code}', [QrCodeController::class, 'show'])->name('qr.show');
        Route::get('/q/{code}/sign-in', [QrCodeController::class, 'signIn'])->name('qr.sign-in');
        Route::post('/q/{code}/found', [QrCodeController::class, 'found'])->middleware('throttle:10,60')->name('qr.found');
    });

    Route::middleware('throttle:60,1')->group(function () {
        // Files shared by link: no sign in, the token is the key.
        Route::get('/s/{token}', [SharedFileController::class, 'show'])->name('files.shared');
        Route::get('/s/{token}/download', [SharedFileController::class, 'download'])->name('files.shared.download');
        Route::get('/s/{token}/raw/{part}', [SharedFileController::class, 'raw'])->whereNumber('part')->name('files.shared.raw');
    });

    // The phone as the computer's camera: no sign in and no session; the link and the first phone's claim are the key.
    Route::prefix('h/{token}')->controller(PhoneHandOffController::class)->middleware('throttle:hand-off')
        ->withoutMiddleware(PhoneHandOffController::STATELESS)->name('hand-off.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/photos', 'photo')->middleware('throttle:hand-off-photos')->name('photos');
            Route::post('/scans', 'scan')->name('scans');
            Route::post('/done', 'done')->name('done');
        });

    Route::middleware(['auth', EnsureUserBelongsToTenant::class, 'session.generation:web', EnsureAccountIsUsable::class])->group(function () {
        Route::view('/paused', 'account-paused')->name('account.paused');
        Route::get('/under-review', fn (Tenancy $tenancy, AccountStatus $status) => $status->state($tenancy->tenant()) === AccountState::Held ? view('account-review') : redirect()->route('tenant.home'))->name('account.review');
        Route::post('/logout', [CompanySignIn::class, 'destroy'])->name('logout');
        // Here rather than Broadcast::routes(), so ResolveTenant runs first and a check outside a company grants
        // nothing.
        Route::match(['get', 'post'], '/broadcasting/auth', [BroadcastController::class, 'authenticate'])->name('broadcasting.auth');

        Route::get('/email/verify', EmailVerificationPromptController::class)->name('verification.notice');
        Route::get('/email/verify/{token}', VerifyEmailController::class)->middleware('throttle:6,1')->name('verification.verify');
        Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])->middleware('throttle:6,1')->name('verification.send');

        Route::view('/', 'tenant.home')->name('tenant.home');
        Route::get('/notifications', NotificationIndex::class)->name('notifications.index');
        Route::get('/inbox', InboxPage::class)->name('inbox');
        Route::get('/resources/dns', DnsReport::class)->name('resources.dns');
        Route::get('/resources/whois', Whois::class)->name('resources.whois');
        Route::get('/resources/mail-check', MailCheck::class)->name('resources.mail-check');
        Route::get('/resources/ip-lookup', IpLookup::class)->name('resources.ip-lookup');
        Route::get('/resources/history', LookupHistory::class)->name('resources.history');
        Route::view('/tasks', 'tasks.index')->middleware('can:tasks.manage')->name('tasks.index');
        Route::get('/maps/{path}', MapProxyController::class)->where('path', 'v2/.+')->middleware('throttle:map-tiles')
            ->withoutMiddleware([TrackingMiddleware::GROUP, ValidateCsrfToken::class])->name('maps.proxy');
        Route::get('/users', Users::class)->middleware('can:users.manage')->name('users.index');
        Route::get('/roles', Roles::class)->middleware('can:users.manage')->name('roles.index');

        Route::post('/switch', SwitchOrganization::class)->name('organization.switch');
        Route::get('/security', CompanySecurity::class)->name('security');
        Route::get('/security/oidc', [OidcController::class, 'link'])->middleware('throttle:10,1')->name('security.oidc');
        Route::get('/settings', TenantSettings::class)->middleware('can:settings.manage')->name('settings');
        Route::get('/settings/found-equipment/preview', [QrCodeController::class, 'preview'])->middleware('can:settings.manage')->name('settings.found-preview');
        Route::get('/settings/data-export', DataExportPage::class)->middleware('can:settings.manage')->name('settings.data-export');
        // Under /settings, never /storage: `storage:link` makes a public/storage folder the web server serves instead.
        Route::get('/settings/storage', StorageSettings::class)->middleware(['can:settings.manage', 'feature:own_storage'])->name('storage.settings');
        Route::get('/settings/vault', VaultSettings::class)->middleware('can:settings.manage')->name('settings.vault');
        Route::get('/settings/api-tokens', ApiTokens::class)->middleware('can:settings.manage')->name('settings.api-tokens');
        Route::get('/settings/sources', SourceSettings::class)->middleware('can:sources.manage')->name('settings.sources');
        Route::get('/settings/packages', SettingsPackages::class)->middleware('can:settings.manage')->name('settings.packages');
        Route::get('/settings/sign-in', SignInSettings::class)->middleware('can:settings.manage')->name('settings.sign-in');
        Route::get('/settings/mail', MailSettings::class)->middleware('can:settings.manage')->name('settings.mail');
        Route::get('/settings/ip-location', IpLocationSettings::class)->middleware('can:settings.manage')->name('settings.ip-location');
        Route::get('/settings/backups', BackupSettings::class)->middleware('can:settings.manage')->name('settings.backups');
        Route::get('/settings/updates', UpdateSettings::class)->middleware('can:settings.manage')->name('settings.updates');
        Route::get('/settings/data-export/{export}', DataExportDownloadController::class)->middleware('can:settings.manage')->name('settings.data-export.download');

        Route::get('/employees', EmployeeIndex::class)->middleware('can:viewAny,'.Employee::class)->name('employees.index');
        Route::middleware(['feature:documentation', 'can:docs.view'])->group(function () {
            Route::get('/docs', DocIndex::class)->name('docs.index');
            Route::get('/docs/new', DocEditor::class)->middleware('can:docs.manage')->name('docs.create');
            // A doc_ id never equals upload.
            Route::get('/docs/upload/{token}', DocumentUpload::class)->middleware(['can:docs.manage', 'throttle:30,1'])->name('docs.upload');
            // Keyed by the upr_ id, so the link's token is never sent again. A doc_ id never equals upload-requests.
            Route::middleware('can:docs.manage')->prefix('docs/upload-requests/{upload}/uploads')->group(function () {
                Route::post('/', [DocumentUploadController::class, 'start'])->middleware('throttle:30,1')->name('docs.upload-requests.uploads.start');
                Route::post('/{token}/chunks/{index}', [DocumentUploadController::class, 'chunk'])->whereNumber('index')->middleware('throttle:2000,1')->name('docs.upload-requests.uploads.chunk');
                Route::post('/{token}/finish', [DocumentUploadController::class, 'finish'])->middleware('throttle:30,1')->name('docs.upload-requests.uploads.finish');
            });
            Route::get('/docs/{page}', DocShow::class)->name('docs.show');
            Route::get('/docs/{page}/edit', DocEditor::class)->middleware('can:docs.manage')->name('docs.edit');
            Route::get('/docs/{page}/history', DocHistory::class)->name('docs.history');
            Route::get('/docs/files/{attachment}', DocAttachmentController::class)->name('docs.attachments.show');
        });
        Route::middleware(['feature:files', 'can:files.view'])->group(function () {
            Route::get('/files', FileIndex::class)->name('files.index');
            Route::middleware('can:files.manage')->prefix('files/uploads')->group(function () {
                Route::post('/', [ChunkedUploadController::class, 'start'])->middleware('throttle:30,1')->name('files.uploads.start');
                Route::post('/{token}/chunks/{index}', [ChunkedUploadController::class, 'chunk'])->whereNumber('index')->middleware('throttle:2000,1')->name('files.uploads.chunk');
                Route::post('/{token}/finish', [ChunkedUploadController::class, 'finish'])->middleware('throttle:30,1')->name('files.uploads.finish');
            });
            Route::get('/files/snippets/new', FileEditor::class)->middleware('can:files.manage')->name('files.snippets.create');
            Route::get('/files/{file}', FileShow::class)->name('files.show');
            Route::get('/files/{file}/edit', FileEditor::class)->middleware('can:files.manage')->name('files.edit');
            Route::get('/files/{file}/download', FileDownloadController::class)->name('files.download');
            Route::get('/files/{file}/image', FileImageController::class)->name('files.image');
            Route::get('/files/{file}/versions/{version}/download', FileDownloadController::class)->name('files.versions.download');
        });
        Route::middleware(['feature:change_log', 'can:changes.view'])->group(function () {
            Route::get('/changes', ChangeIndex::class)->name('changes.index');
            Route::get('/changes/new', ChangeEditor::class)->middleware('can:changes.manage')->name('changes.create');
            Route::get('/changes/{change}', ChangeShow::class)->name('changes.show');
            Route::get('/changes/{change}/edit', ChangeEditor::class)->middleware('can:changes.manage')->name('changes.edit');
        });
        Route::middleware(['feature:network', 'can:network.view'])->prefix('network')->group(function () {
            Route::get('/vlans', VlanIndex::class)->name('network.vlans');
            Route::get('/subnets', SubnetIndex::class)->name('network.subnets');
            Route::get('/subnets/{subnet}', SubnetShow::class)->name('network.subnets.show');
            Route::get('/circuits', CircuitIndex::class)->name('network.circuits');
            Route::get('/circuits/{circuit}', CircuitShow::class)->name('network.circuits.show');
            Route::get('/private-networks', PrivateNetworkIndex::class)->name('network.private-networks');
            Route::get('/circuit-map', CircuitMapPage::class)->name('network.circuit-map');
            Route::get('/circuit-map/data', CircuitMapDataController::class)->middleware('throttle:120,1')->name('network.circuit-map.data');
            Route::get('/racks', RackIndex::class)->name('network.racks');
            Route::get('/racks/{rack}', RackShow::class)->name('network.racks.show');
            Route::get('/racks/{rack}/walkthrough', RackWalkthrough::class)->name('network.racks.walkthrough');
            Route::get('/racks/{rack}/export.{format}', RackExportController::class)->middleware('throttle:20,1')->whereIn('format', ['pdf', 'csv'])->name('network.racks.export');
            Route::get('/rooms', RoomIndex::class)->name('network.rooms');
            Route::get('/rooms/{room}', RoomShow::class)->name('network.rooms.show');
            Route::get('/equipment/{asset}/ports', PortMap::class)->middleware('can:view,asset')->name('network.ports');
        });
        Route::middleware('can:network.view')->prefix('network')->group(function () {
            Route::get('/clusters', ClusterIndex::class)->name('network.clusters');
            Route::get('/clusters/{cluster}', ClusterShow::class)->name('network.clusters.show');
            Route::get('/virtual-machines', VirtualMachineIndex::class)->name('network.vms');
            Route::get('/virtual-machines/{virtualMachine}', VirtualMachineShow::class)->name('network.vms.show');
        });
        Route::get('/links', LinkIndex::class)->name('links.index');
        Route::middleware(['feature:services', 'can:services.view'])->group(function () {
            Route::get('/services', ServiceIndex::class)->name('services.index');
            Route::get('/services/{service}', ServiceShow::class)->name('services.show');
        });
        Route::get('/vault', VaultIndex::class)->middleware('feature:vault')->name('vault.index');
        Route::middleware(['feature:licenses', 'can:licenses.view'])->group(function () {
            Route::get('/software', SoftwareIndex::class)->name('software.index');
            Route::get('/software/{software}', SoftwareShow::class)->name('software.show');
        });
        Route::middleware(['feature:checklists', 'can:checklists.view'])->group(function () {
            Route::get('/checklists', ChecklistIndex::class)->name('checklists.index');
            Route::get('/checklists/{checklist}', ChecklistShow::class)->name('checklists.show');
        });
        Route::middleware(['feature:label_templates', 'can:tags.manage'])->group(function () {
            Route::get('/configure/labels', LabelTemplateIndex::class)->name('configure.labels');
            Route::get('/configure/labels/{template}/preview', LabelPreviewController::class)->middleware('throttle:30,1')->name('configure.labels.preview');
        });
        Route::get('/configure/checklists', ChecklistTemplateIndex::class)->middleware(['feature:checklists', 'can:checklists.templates'])->name('configure.checklists');
        Route::get('/vendors/{vendor}', VendorShow::class)->middleware('can:assets.view')->name('vendors.show');
        Route::get('/locations/{location}', LocationShow::class)->middleware('can:view,location')->name('locations.show');
        Route::get('/employees/{employee}', EmployeeShow::class)->middleware('can:view,employee')->name('employees.show');

        Route::get('/incoming-updates', IncomingUpdates::class)->middleware('can:incoming.review')->name('incoming.index');
        Route::get('/incoming-updates/imports/{batch}', ReviewImport::class)->middleware('can:imports.run')->name('incoming.imports.show');
        Route::get('/incoming-updates/imports/{batch}/changes', ReviewChanges::class)->middleware('can:imports.run')->name('incoming.imports.changes');
        Route::get('/activity', ActivityIndex::class)->middleware('can:audit.view')->name('activity.index');
        Route::get('/configure/{list}', OrganizationListIndex::class)->whereIn('list', ['locations', 'departments', 'accessories'])
            ->middleware('can:catalog.manage')->name('configure.list');
        Route::get('/configure/{kind}', CatalogIndex::class)->whereIn('kind', ['types', 'makes'])->middleware('can:catalog.manage')->name('configure.catalog');
        Route::get('/configure/vendors', VendorIndex::class)->middleware('can:catalog.manage')->name('configure.vendors');
        Route::get('/configure/device-models', DeviceModelIndex::class)->middleware('can:assets.create')->name('configure.device-models');
        Route::get('/renewals', RenewalsCalendar::class)->middleware('can:assets.view')->name('renewals.index');
        Route::get('/warranty-contracts', WarrantyContractIndex::class)->middleware('can:assets.view')->name('warranty-contracts.index');
        Route::get('/configure/statuses', StatusIndex::class)->middleware('can:catalog.manage')->name('configure.statuses');
        Route::get('/custom-fields', CustomFieldIndex::class)->middleware('can:catalog.manage')->name('custom-fields.index');
        Route::get('/tag-series', TagSeriesIndex::class)->middleware('can:tags.manage')->name('tag-series.index');

        Route::get('/assets', AssetIndex::class)->middleware('can:viewAny,'.Asset::class)->name('assets.index');
        Route::get('/library/images/{image}', DeviceImageController::class)->name('library.image');
        Route::get('/assets/create', AssetForm::class)->middleware('can:create,'.Asset::class)->name('assets.create');
        Route::get('/status-tags', [StatusTagController::class, 'many'])->middleware('can:viewAny,'.Asset::class)->name('assets.status-tags');
        Route::get('/assets/unreturned', UnreturnedIndex::class)->middleware('can:viewAny,'.Asset::class)->name('assets.unreturned');
        Route::get('/lookup', LookupController::class)->name('assets.lookup');
        Route::get('/open/{record}', OpenRecordController::class)->name('records.open');
        Route::get('/assets/{asset}/label', LabelController::class)->middleware(['can:view,asset', 'throttle:60,1'])->name('assets.label');
        Route::get('/assets/{asset}/status-tag', [StatusTagController::class, 'one'])->middleware('can:view,asset')->name('assets.status-tag');
        Route::get('/assets/{asset}', AssetShow::class)->middleware('can:view,asset')->name('assets.show');
        Route::get('/assets/{asset}/edit', AssetForm::class)->middleware('can:update,asset')->name('assets.edit');
    });
});

// An address no route matches still runs the web middleware, so its 404 is recorded on the visit.
Route::fallback(fn () => abort(404));
