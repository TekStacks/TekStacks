<?php

use App\Api\ApiHost;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\ChangeController;
use App\Http\Controllers\Api\ChecklistController;
use App\Http\Controllers\Api\ChecklistTemplateController;
use App\Http\Controllers\Api\DocController;
use App\Http\Controllers\Api\DocSpaceController;
use App\Http\Controllers\Api\DocUploadRequestController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\IncomingUpdateController;
use App\Http\Controllers\Api\LicenseController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\ListController;
use App\Http\Controllers\Api\LocationImageController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\NetworkController;
use App\Http\Controllers\Api\PortController;
use App\Http\Controllers\Api\RackController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\RenewalController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SoftwareController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\VirtualizationController;
use App\Http\Controllers\Api\WarrantyContractController;
use App\Http\Controllers\ApiReferenceController;
use App\Http\Middleware\AuthenticateApiToken;
use Illuminate\Support\Facades\Route;

/*
| Stateless: no session, no cookies, no CSRF, no visitor tracking. Every route names its permission and plan feature
| with api.allows. No route deletes or merges anything, and none reaches the Vault, users, roles, settings, billing,
| sign in connections or the activity log.
*/

ApiHost::routes(function () {
    Route::prefix('v1')->middleware(AuthenticateApiToken::class)->group(function () {
        Route::get('/me', MeController::class)->name('api.me');

        // Many adds and edits in one call, each checked as when sent alone.
        Route::post('/batch', BatchController::class)->middleware('api.idempotent')->name('api.batch');

        Route::controller(ReferenceController::class)->group(function () {
            Route::get('/statuses', 'statuses')->middleware('api.allows:assets.view');
            Route::get('/types', 'types')->middleware('api.allows:assets.view');
            Route::get('/makes', 'makes')->middleware('api.allows:assets.view');
            Route::get('/locations', 'locations')->middleware('api.allows:assets.view|employees.view|network.view');
            Route::get('/departments', 'departments')->middleware('api.allows:assets.view|employees.view');
            Route::get('/accessories', 'accessories')->middleware('api.allows:assets.view');
            Route::get('/vendors', 'vendors')->middleware('api.allows:assets.view|services.view|licenses.view|network.view');
            Route::get('/custom-fields', 'customFields')->middleware('api.allows:assets.view');
            Route::get('/tag-series', 'tagSeries')->middleware('api.allows:assets.view');
            Route::get('/checklist-templates', 'checklistTemplates')->middleware('api.allows:checklists.view,checklists');
            Route::get('/device-library', 'deviceLibrary')->middleware('api.allows:assets.view|network.view');
        });

        Route::controller(ListController::class)->group(function () {
            Route::post('/locations', 'addLocation')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/locations/{location}', 'editLocation')->middleware('api.allows:catalog.manage');
            Route::post('/locations/{location}/archive', 'archiveLocation')->middleware('api.allows:catalog.manage');
            Route::post('/locations/{location}/unarchive', 'unarchiveLocation')->middleware('api.allows:catalog.manage');
            Route::post('/departments', 'addDepartment')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/departments/{department}', 'editDepartment')->middleware('api.allows:catalog.manage');
            Route::post('/departments/{department}/archive', 'archiveDepartment')->middleware('api.allows:catalog.manage');
            Route::post('/departments/{department}/unarchive', 'unarchiveDepartment')->middleware('api.allows:catalog.manage');
            Route::post('/accessories', 'addAccessory')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/accessories/{accessory}', 'editAccessory')->middleware('api.allows:catalog.manage');
            Route::post('/accessories/{accessory}/archive', 'archiveAccessory')->middleware('api.allows:catalog.manage');
            Route::post('/accessories/{accessory}/unarchive', 'unarchiveAccessory')->middleware('api.allows:catalog.manage');
            Route::post('/vendors', 'addVendor')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/vendors/{vendor}', 'editVendor')->middleware('api.allows:catalog.manage');
            Route::post('/vendors/{vendor}/archive', 'archiveVendor')->middleware('api.allows:catalog.manage');
            Route::post('/vendors/{vendor}/unarchive', 'unarchiveVendor')->middleware('api.allows:catalog.manage');
            Route::post('/statuses', 'addStatus')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/statuses/{status}', 'editStatus')->middleware('api.allows:catalog.manage');
            Route::post('/statuses/{status}/archive', 'archiveStatus')->middleware('api.allows:catalog.manage');
            Route::post('/statuses/{status}/unarchive', 'unarchiveStatus')->middleware('api.allows:catalog.manage');
            Route::post('/types', 'addType')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/types/{type}', 'editType')->middleware('api.allows:catalog.manage');
            Route::post('/types/{type}/archive', 'archiveType')->middleware('api.allows:catalog.manage');
            Route::post('/types/{type}/unarchive', 'unarchiveType')->middleware('api.allows:catalog.manage');
            Route::post('/makes', 'addMake')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/makes/{make}', 'editMake')->middleware('api.allows:catalog.manage');
            Route::post('/makes/{make}/archive', 'archiveMake')->middleware('api.allows:catalog.manage');
            Route::post('/makes/{make}/unarchive', 'unarchiveMake')->middleware('api.allows:catalog.manage');
            Route::post('/custom-fields', 'addCustomField')->middleware(['api.allows:catalog.manage', 'api.idempotent']);
            Route::patch('/custom-fields/{field}', 'editCustomField')->middleware('api.allows:catalog.manage');
            Route::post('/custom-fields/{field}/archive', 'archiveCustomField')->middleware('api.allows:catalog.manage');
            Route::post('/custom-fields/{field}/unarchive', 'unarchiveCustomField')->middleware('api.allows:catalog.manage');
            Route::post('/tag-series', 'addTagSeries')->middleware(['api.allows:tags.manage', 'api.idempotent']);
            Route::patch('/tag-series/{series}', 'editTagSeries')->middleware('api.allows:tags.manage');
            Route::post('/tag-series/{series}/archive', 'archiveTagSeries')->middleware('api.allows:tags.manage');
            Route::post('/tag-series/{series}/unarchive', 'unarchiveTagSeries')->middleware('api.allows:tags.manage');
        });

        Route::post('/locations/{location}/image', ['uses' => LocationImageController::class.'@set', AuthenticateApiToken::BODY => 'either'])
            ->middleware('api.allows:files.manage,files');
        Route::post('/locations/{location}/image/remove', [LocationImageController::class, 'remove'])->middleware('api.allows:files.manage,files');

        Route::controller(EquipmentController::class)->prefix('equipment')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:assets.view');
            Route::post('/', 'store')->middleware(['api.allows:assets.create', 'api.idempotent']);
            Route::get('/unreturned', 'unreturned')->middleware('api.allows:assets.view');
            Route::get('/{asset}', 'show')->middleware('api.allows:assets.view');
            Route::patch('/{asset}', 'update')->middleware('api.allows:assets.update');
            Route::get('/{asset}/custody', 'custody')->middleware('api.allows:assets.view');
            Route::post('/{asset}/assign', 'assign')->middleware('api.allows:assets.assign');
            Route::post('/{asset}/check-in', 'checkIn')->middleware('api.allows:assets.assign');
            Route::post('/{asset}/move', 'move')->middleware('api.allows:assets.assign');
            Route::post('/{asset}/dispose', 'dispose')->middleware('api.allows:assets.dispose');
        });
        Route::controller(WarrantyContractController::class)->prefix('warranty-contracts')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:assets.view');
            Route::post('/', 'store')->middleware(['api.allows:assets.update', 'api.idempotent']);
            Route::get('/{contract}', 'show')->middleware('api.allows:assets.view');
            Route::patch('/{contract}', 'update')->middleware('api.allows:assets.update');
            Route::post('/{contract}/attach', 'attach')->middleware('api.allows:assets.update');
        });

        Route::controller(EmployeeController::class)->prefix('employees')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:employees.view');
            Route::post('/', 'store')->middleware(['api.allows:employees.manage', 'api.idempotent']);
            Route::get('/{employee}', 'show')->middleware('api.allows:employees.view');
            Route::patch('/{employee}', 'update')->middleware('api.allows:employees.manage');
            Route::post('/{employee}/leave', 'leave')->middleware('api.allows:employees.manage');
            Route::post('/{employee}/return', 'return')->middleware('api.allows:employees.manage');
        });

        Route::controller(ServiceController::class)->prefix('services')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:services.view,services');
            Route::post('/', 'store')->middleware(['api.allows:services.manage,services', 'api.idempotent']);
            Route::get('/{service}', 'show')->middleware('api.allows:services.view,services');
            Route::patch('/{service}', 'update')->middleware('api.allows:services.manage,services');
            Route::post('/{service}/renew', 'renew')->middleware('api.allows:services.manage,services');
        });
        Route::get('/renewals', RenewalController::class)->middleware('api.allows:assets.view');

        // Never a license key.
        Route::controller(SoftwareController::class)->prefix('software')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:licenses.view,licenses');
            Route::post('/', 'store')->middleware(['api.allows:licenses.manage,licenses', 'api.idempotent']);
            Route::get('/{software}', 'show')->middleware('api.allows:licenses.view,licenses');
            Route::patch('/{software}', 'update')->middleware('api.allows:licenses.manage,licenses');
        });
        Route::controller(LicenseController::class)->group(function () {
            Route::post('/software/{software}/licenses', 'store')->middleware(['api.allows:licenses.manage,licenses', 'api.idempotent']);
            Route::get('/licenses', 'index')->middleware('api.allows:licenses.view,licenses');
            Route::get('/licenses/{license}', 'show')->middleware('api.allows:licenses.view,licenses');
            Route::patch('/licenses/{license}', 'update')->middleware('api.allows:licenses.manage,licenses');
            Route::get('/licenses/{license}/seats', 'seats')->middleware('api.allows:licenses.view,licenses');
            Route::post('/licenses/{license}/seats', 'give')->middleware(['api.allows:licenses.manage,licenses', 'api.idempotent']);
            Route::post('/licenses/{license}/seats/{seat}/take-back', 'takeBack')->middleware('api.allows:licenses.manage,licenses');
        });

        Route::middleware('api.allows:network.view,network')->group(function () {
            Route::controller(NetworkController::class)->group(function () {
                Route::get('/vlans', 'vlans');
                Route::get('/vlans/{vlan}', 'vlan');
                Route::get('/subnets', 'subnets');
                Route::get('/subnets/{subnet}', 'subnet');
                Route::get('/subnets/{subnet}/ranges', 'ranges');
                Route::get('/subnets/{subnet}/ranges/{range}', 'range');
                Route::get('/subnets/{subnet}/addresses', 'addresses');
                Route::get('/subnets/{subnet}/addresses/{address}', 'address');
                Route::get('/circuits', 'circuits');
                Route::get('/circuits/{circuit}', 'circuit');
                Route::get('/private-networks', 'privateNetworks');
                Route::get('/private-networks/{privateNetwork}', 'privateNetwork');
                Route::get('/published-services', 'publishedServices');
                Route::get('/published-services/{publishedService}', 'publishedService');
                Route::get('/rooms', 'rooms');
                Route::get('/rooms/{room}', 'room');
                Route::get('/power-circuits', 'powerCircuits');
                Route::get('/power-circuits/{powerCircuit}', 'powerCircuit');
            });
            Route::controller(RackController::class)->group(function () {
                Route::get('/racks', 'index');
                Route::get('/racks/{rack}', 'show');
                Route::get('/racks/{rack}/items', 'items');
                Route::get('/racks/{rack}/items/{item}', 'item');
            });
            Route::controller(PortController::class)->group(function () {
                Route::get('/equipment/{asset}/ports', 'ports');
                Route::get('/equipment/{asset}/ports/{number}', 'port')->whereNumber('number');
                Route::get('/equipment/{asset}/lags', 'lags');
                Route::get('/equipment/{asset}/lags/{lag}', 'lag');
                Route::get('/equipment/{asset}/power', 'power');
                Route::get('/cables', 'cables');
                Route::get('/cables/{cable}', 'cable');
            });
        });
        Route::middleware('api.allows:network.manage,network')->group(function () {
            Route::controller(NetworkController::class)->group(function () {
                Route::post('/vlans', 'storeVlan')->middleware('api.idempotent');
                Route::patch('/vlans/{vlan}', 'updateVlan');
                Route::post('/subnets', 'storeSubnet')->middleware('api.idempotent');
                Route::patch('/subnets/{subnet}', 'updateSubnet');
                Route::post('/subnets/{subnet}/ranges', 'storeRange')->middleware('api.idempotent');
                Route::patch('/subnets/{subnet}/ranges/{range}', 'updateRange');
                Route::post('/subnets/{subnet}/addresses', 'storeAddress')->middleware('api.idempotent');
                Route::patch('/subnets/{subnet}/addresses/{address}', 'updateAddress');
                Route::post('/subnets/{subnet}/addresses/{address}/release', 'releaseAddress');
                Route::post('/circuits', 'storeCircuit')->middleware('api.idempotent');
                Route::patch('/circuits/{circuit}', 'updateCircuit');
                Route::post('/private-networks', 'storePrivateNetwork')->middleware('api.idempotent');
                Route::patch('/private-networks/{privateNetwork}', 'updatePrivateNetwork');
                Route::post('/published-services', 'storePublishedService')->middleware('api.idempotent');
                Route::patch('/published-services/{publishedService}', 'updatePublishedService');
                Route::post('/rooms', 'storeRoom')->middleware('api.idempotent');
                Route::patch('/rooms/{room}', 'updateRoom');
                Route::post('/power-circuits', 'storePowerCircuit')->middleware('api.idempotent');
                Route::patch('/power-circuits/{powerCircuit}', 'updatePowerCircuit');
            });
            Route::controller(RackController::class)->group(function () {
                Route::post('/racks', 'store')->middleware('api.idempotent');
                Route::patch('/racks/{rack}', 'update');
                Route::post('/racks/{rack}/items', 'storeItem')->middleware('api.idempotent');
                Route::patch('/racks/{rack}/items/{item}', 'updateItem');
                Route::post('/racks/{rack}/items/{item}/remove', 'removeItem');
                Route::post('/equipment/{asset}/rack', 'place');
                Route::post('/equipment/{asset}/unrack', 'unrack');
            });
            Route::controller(PortController::class)->group(function () {
                Route::patch('/equipment/{asset}/ports/{number}', 'updatePort')->whereNumber('number');
                Route::post('/equipment/{asset}/ports/layout', 'layout');
                Route::post('/equipment/{asset}/lags', 'storeLag')->middleware('api.idempotent');
                Route::patch('/equipment/{asset}/lags/{lag}', 'updateLag');
                Route::post('/equipment/{asset}/lags/{lag}/remove', 'removeLag');
                Route::patch('/equipment/{asset}/power', 'updatePower');
                Route::post('/equipment/{asset}/power/feeds', 'storeFeed')->middleware('api.idempotent');
                Route::post('/equipment/{asset}/power/feeds/{feed}/remove', 'removeFeed');
                Route::post('/cables', 'connect')->middleware('api.idempotent');
                Route::patch('/cables/{cable}', 'updateCable');
                Route::post('/cables/{cable}/disconnect', 'disconnect');
            });
        });

        Route::controller(VirtualizationController::class)->group(function () {
            Route::get('/clusters', 'clusters')->middleware('api.allows:network.view');
            Route::post('/clusters', 'storeCluster')->middleware(['api.allows:network.manage', 'api.idempotent']);
            Route::get('/clusters/{cluster}', 'cluster')->middleware('api.allows:network.view');
            Route::patch('/clusters/{cluster}', 'updateCluster')->middleware('api.allows:network.manage');
            Route::post('/clusters/{cluster}/archive', 'archiveCluster')->middleware('api.allows:network.manage');
            Route::post('/clusters/{cluster}/unarchive', 'unarchiveCluster')->middleware('api.allows:network.manage');
            Route::get('/virtual-machines', 'machines')->middleware('api.allows:network.view');
            Route::post('/virtual-machines', 'storeMachine')->middleware(['api.allows:network.manage', 'api.idempotent']);
            Route::get('/virtual-machines/{machine}', 'machine')->middleware('api.allows:network.view');
            Route::patch('/virtual-machines/{machine}', 'updateMachine')->middleware('api.allows:network.manage');
            Route::post('/virtual-machines/{machine}/decommission', 'decommission')->middleware('api.allows:network.manage');
        });

        // Read by any token: everyone in the company sees links.
        Route::controller(LinkController::class)->prefix('links')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->middleware(['api.allows:links.manage', 'api.idempotent']);
            Route::get('/{link}', 'show');
            Route::patch('/{link}', 'update')->middleware('api.allows:links.manage');
            Route::post('/{link}/archive', 'archive')->middleware('api.allows:links.manage');
            Route::post('/{link}/unarchive', 'unarchive')->middleware('api.allows:links.manage');
        });

        // Before /docs/{doc}, which would match upload-requests and spaces.
        Route::controller(DocUploadRequestController::class)->prefix('docs/upload-requests')->group(function () {
            Route::post('/', 'store')->middleware(['api.allows:docs.manage,documentation', 'api.idempotent:60']);
            Route::get('/{upload_request}', 'show')->middleware('api.allows:docs.manage,documentation');
        });
        Route::controller(DocSpaceController::class)->prefix('docs/spaces')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:docs.view,documentation');
            Route::post('/', 'store')->middleware(['api.allows:docs.manage,documentation', 'api.idempotent']);
            Route::get('/{space}', 'show')->middleware('api.allows:docs.view,documentation');
            Route::patch('/{space}', 'update')->middleware('api.allows:docs.manage,documentation');
            Route::post('/{space}/archive', 'archive')->middleware('api.allows:docs.manage,documentation');
        });
        Route::controller(DocController::class)->prefix('docs')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:docs.view,documentation');
            Route::post('/', 'store')->middleware(['api.allows:docs.manage,documentation', 'api.idempotent']);
            Route::get('/{doc}', 'show')->middleware('api.allows:docs.view,documentation');
            Route::patch('/{doc}', 'update')->middleware('api.allows:docs.manage,documentation');
            Route::post('/{doc}/archive', 'archive')->middleware('api.allows:docs.manage,documentation');
            Route::post('/{doc}/unarchive', 'unarchive')->middleware('api.allows:docs.manage,documentation');
            Route::get('/{doc}/revisions', 'revisions')->middleware('api.allows:docs.view,documentation');
            Route::get('/{doc}/revisions/{revision}', 'revision')->middleware('api.allows:docs.view,documentation');
            Route::post('/{doc}/revisions/{revision}/restore', 'restore')->middleware('api.allows:docs.manage,documentation');
            Route::get('/{doc}/attachments/{attachment}', 'attachment')->middleware('api.allows:docs.view,documentation');
            Route::post('/{doc}/attachments', ['uses' => DocController::class.'@upload', AuthenticateApiToken::BODY => 'multipart'])
                ->middleware(['api.allows:docs.manage,documentation', 'api.idempotent']);
        });

        // Never a share link.
        Route::controller(FileController::class)->group(function () {
            Route::get('/files', 'index')->middleware('api.allows:files.view,files');
            Route::get('/files/{file}', 'show')->middleware('api.allows:files.view,files');
            Route::get('/files/{file}/versions', 'versions')->middleware('api.allows:files.view,files');
            Route::get('/files/{file}/download', 'download')->middleware('api.allows:files.view,files');
            Route::post('/files/{file}/archive', 'archive')->middleware('api.allows:files.manage,files');
            Route::post('/files/{file}/unarchive', 'unarchive')->middleware('api.allows:files.manage,files');
            Route::post('/files/{file}/versions/{version}/restore', 'restore')->middleware('api.allows:files.manage,files');
            Route::post('/uploads', 'startUpload')->middleware('api.allows:files.manage,files');
            Route::post('/uploads/{upload}/chunks/{index}', ['uses' => FileController::class.'@chunk', AuthenticateApiToken::BODY => 'raw'])
                ->whereNumber('index')->middleware('api.allows:files.manage,files');
            Route::post('/uploads/{upload}/finish', 'finishUpload')->middleware(['api.allows:files.manage,files', 'api.idempotent']);
            Route::post('/snippets', 'storeSnippet')->middleware(['api.allows:files.manage,files', 'api.idempotent']);
            Route::patch('/snippets/{file}', 'updateSnippet')->middleware('api.allows:files.manage,files');
        });

        // Nobody is assigned to a checklist: users are not in the API.
        Route::controller(ChecklistTemplateController::class)->prefix('checklist-templates')->group(function () {
            Route::post('/', 'store')->middleware(['api.allows:checklists.templates,checklists', 'api.idempotent']);
            Route::patch('/{template}', 'update')->middleware('api.allows:checklists.templates,checklists');
            Route::post('/{template}/archive', 'archive')->middleware('api.allows:checklists.templates,checklists');
            Route::post('/{template}/unarchive', 'unarchive')->middleware('api.allows:checklists.templates,checklists');
        });

        Route::controller(ChecklistController::class)->prefix('checklists')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:checklists.view,checklists');
            Route::post('/', 'store')->middleware(['api.allows:checklists.manage,checklists', 'api.idempotent']);
            Route::get('/{checklist}', 'show')->middleware('api.allows:checklists.view,checklists');
            Route::patch('/{checklist}', 'update')->middleware('api.allows:checklists.manage,checklists');
            Route::post('/{checklist}/steps', 'addStep')->middleware(['api.allows:checklists.manage,checklists', 'api.idempotent']);
            Route::post('/{checklist}/steps/{step}/tick', 'tick')->middleware('api.allows:checklists.manage,checklists');
            Route::post('/{checklist}/steps/{step}/untick', 'untick')->middleware('api.allows:checklists.manage,checklists');
            Route::post('/{checklist}/cancel', 'cancel')->middleware('api.allows:checklists.manage,checklists');
            Route::post('/{checklist}/reopen', 'reopen')->middleware('api.allows:checklists.manage,checklists');
        });

        // No approve: approving is a person's act.
        Route::controller(ChangeController::class)->prefix('changes')->group(function () {
            Route::get('/', 'index')->middleware('api.allows:changes.view,change_log');
            Route::post('/', 'store')->middleware(['api.allows:changes.manage,change_log', 'api.idempotent']);
            Route::get('/{change}', 'show')->middleware('api.allows:changes.view,change_log');
            Route::patch('/{change}', 'update')->middleware('api.allows:changes.manage,change_log');
            Route::post('/{change}/done', 'done')->middleware('api.allows:changes.manage,change_log');
            Route::post('/{change}/rolled-back', 'rolledBack')->middleware('api.allows:changes.manage,change_log');
            Route::post('/{change}/cancel', 'cancel')->middleware('api.allows:changes.manage,change_log');
        });

        // Spreadsheet imports are started only in the app.
        Route::controller(IncomingUpdateController::class)->prefix('incoming-updates')->middleware('api.allows:incoming.review')->group(function () {
            Route::get('/', 'index');
            Route::get('/{update}', 'show');
            Route::post('/{update}/apply', 'apply');
            Route::post('/{update}/reject', 'reject');
        });

        // A token's task is unassigned.
        Route::controller(TaskController::class)->prefix('tasks')->middleware('api.allows:tasks.manage')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->middleware('api.idempotent');
            Route::get('/{task}', 'show');
            Route::patch('/{task}', 'update');
            Route::post('/{task}/complete', 'complete');
            Route::post('/{task}/reopen', 'reopen');
        });
    });

    Route::get('/docs/{path?}', ApiReferenceController::class)->where('path', '[A-Za-z0-9._/-]*')->name('api.reference');

    // Without this, the web group's fallback would answer with a session.
    Route::any('/{path}', fn () => response()->json(['message' => 'Not found.'], 404))->where('path', '.*')->fallback();
});
