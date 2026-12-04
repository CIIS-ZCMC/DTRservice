<?php

use App\Http\Controllers\BiometricsController;
use App\Http\Controllers\CommandRunnerController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceLogAlertController;
use App\Http\Controllers\DeviceLogController;
use App\Http\Controllers\DtrReportController;
use App\Http\Controllers\TimeRecordController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Device management routes
Route::get('/devices', [DeviceController::class, 'index']);
Route::get('/devices/paginated', [DeviceController::class, 'getPaginatedDevices']);
Route::get('/devices/all', [DeviceController::class, 'getAllWithStatus']);
Route::post('/devices', [DeviceController::class, 'store']);
Route::match(['get', 'post'], '/devices/test-all', [DeviceController::class, 'testAllConnections']);
Route::match(['get', 'post'], '/devices/sync-time-all', [DeviceController::class, 'syncAllTime']);
Route::post('/devices/restart-batch', [DeviceController::class, 'restartBatch']);
Route::match(['get', 'post'], '/devices/pull-logs', [DeviceController::class, 'pullLogs']);
Route::match(['get', 'post'], '/devices/{id}/pull-logs', [DeviceController::class, 'pullDeviceLogs']);
Route::match(['get', 'post'], '/devices/request-resend', [DeviceController::class, 'requestLogResend']);
Route::match(['get', 'post'], '/devices/{id}/request-resend', [DeviceController::class, 'requestDeviceLogResend']);
Route::match(['get', 'post'], '/devices/clear-logs', [DeviceController::class, 'clearAttendanceLogs']);
Route::match(['get', 'post'], '/devices/{id}/clear-logs', [DeviceController::class, 'clearDeviceAttendanceLogs']);

// Device logs routes
Route::get('/device-logs', [DeviceLogController::class, 'index']);
Route::post('/device-logs', [DeviceLogController::class, 'store']);
Route::match(['get', 'post'], '/manual-punch', [DeviceLogController::class, 'manualPunch']);
Route::match(['get', 'post'], '/device-logs/manual', [DeviceLogController::class, 'manualPunch']);
Route::match(['get', 'post'], '/device-logs/prune', [DeviceController::class, 'pruneDatabaseLogs']);
Route::get('/device-logs/{id}', [DeviceLogController::class, 'show'])->whereNumber('id');
Route::get('/devices/{id}/status', [DeviceController::class, 'status']);
Route::match(['get', 'post'], '/devices/{id}/test-connection', [DeviceController::class, 'testConnection']);
Route::match(['put', 'post', 'patch'], '/devices/{id}/name', [DeviceController::class, 'updateName']);
Route::match(['put', 'post', 'patch'], '/devices/{id}/roles', [DeviceController::class, 'updateRoles']);
Route::post('/dtr-device-updatedevicestatus', [DeviceController::class, 'updateDeviceStatusLegacy']);
Route::get('/devices/{id}', [DeviceController::class, 'show']);
Route::get('/devices/{id}/power-off', [DeviceController::class, 'powerOff']);
Route::match(['get', 'post'], '/devices/{id}/sync-time', [DeviceController::class, 'syncTime']);
Route::match(['get', 'post'], '/devices/{id}/restart', [DeviceController::class, 'restart']);

// Time record routes
Route::get('/time-records', [TimeRecordController::class, 'index']);
Route::get('/time-records/{biometricId}/{date}', [TimeRecordController::class, 'show']);

Route::get('/compute-dtr/{biometricId}/{date}', [TimeRecordController::class, 'computeDTR']);

// DTR Report routes
Route::middleware('dtr.token')->group(function () {
    Route::get('/dtr/report/{biometricId}/{year}/{month}', [DtrReportController::class, 'generate']);
    Route::get('/dtr/download/{biometricId}/{year}/{month}', [DtrReportController::class, 'download']);
    Route::get('/dtr/json/{biometricId}/{year}/{month}', [DtrReportController::class, 'json']);
    Route::get('/dtr/print-logs', [DeviceLogAlertController::class, 'printDtrLogs']);
});

// DTR Self-service
Route::get('/dtr-self', [DtrReportController::class, 'dtrSelf']);

// Biometrics duplicate templates check
Route::get('/biometrics/check-duplicates', [BiometricsController::class, 'checkDuplicates']);
Route::get('/biometrics/{pin}/duplicates', [BiometricsController::class, 'checkDuplicates']);

// HRBLIZ Biometrics Mapping & Management
Route::prefix('biometrics/hrbliz')->group(function () {
    Route::get('/list', [\App\Http\Controllers\BiometricHrblizMappingController::class, 'list']);
    Route::post('/update', [\App\Http\Controllers\BiometricHrblizMappingController::class, 'updateSingle']);
    Route::post('/analyze', [\App\Http\Controllers\BiometricHrblizMappingController::class, 'analyze']);
    Route::post('/batch-merge', [\App\Http\Controllers\BiometricHrblizMappingController::class, 'batchMerge']);
    Route::get('/candidates', [\App\Http\Controllers\BiometricHrblizMappingController::class, 'searchCandidates']);
    Route::get('/sample', [\App\Http\Controllers\BiometricHrblizMappingController::class, 'getSampleData']);
});

// Command runner routes
Route::get('/command-runner/manifest', [CommandRunnerController::class, 'getManifest']);
Route::get('/command-runner/employees', [CommandRunnerController::class, 'searchEmployees']);
Route::post('/command-runner/run', [CommandRunnerController::class, 'runCommand']);

