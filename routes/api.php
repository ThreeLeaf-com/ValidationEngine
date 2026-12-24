<?php

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use ThreeLeaf\ValidationEngine\Http\Controllers\Api\RuleController;
use ThreeLeaf\ValidationEngine\Http\Controllers\Api\ValidatorController;
use ThreeLeaf\ValidationEngine\Http\Controllers\Api\ValidatorRuleController;
use ThreeLeaf\ValidationEngine\Http\RouteProtection;

/* This check is here, not in the service provider, so that it also covers an application that includes this file.
 * The same class is middleware of the routes, because Laravel does not load this file when the routes are cached. */
RouteProtection::assertProtected(Route::getFacadeRoot());

/* Without SubstituteBindings, {rule} and {validator} give the controllers an empty model instead of the stored one. */
Route::middleware([RouteProtection::class, SubstituteBindings::class])->group(function () {
    Route::apiResource('rules', RuleController::class);

    Route::apiResource('validators', ValidatorController::class);
    Route::post('/validators/validate', [ValidatorController::class, 'doValidation']);

    /* Another text in the path is not found. Without this, PostgreSQL raises an error for it. */
    Route::prefix('validator-rules')->whereUuid(['validator_id', 'rule_id'])->group(function () {
        Route::get('/', [ValidatorRuleController::class, 'index']);
        Route::post('/', [ValidatorRuleController::class, 'store']);
        Route::get('{validator_id}/{rule_id}', [ValidatorRuleController::class, 'show']);
        Route::put('{validator_id}/{rule_id}', [ValidatorRuleController::class, 'update']);
        Route::delete('{validator_id}/{rule_id}', [ValidatorRuleController::class, 'destroy']);
    });
});
