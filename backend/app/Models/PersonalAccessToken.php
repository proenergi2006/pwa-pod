<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Pins Sanctum's token model to the `mysql` (ospod) connection explicitly.
 *
 * Without this, Eloquent::newRelatedInstance() silently propagates the
 * PARENT model's connection onto any related model that has no explicit
 * $connection of its own (Model::newRelatedInstance() sets the child's
 * connection to the parent's whenever the child hasn't already declared one).
 * Because Driver::createToken() creates tokens via a morphMany relation
 * starting from Driver (connection = 'operational'), the stock
 * Laravel\Sanctum\PersonalAccessToken model — which has no $connection of
 * its own — silently inherited 'operational' and wrote real driver tokens
 * into `proenergi.personal_access_tokens` instead of `ospod`. Confirmed by
 * inspecting query logs during Fase 0 testing (23 Agustus 2026) after tokens
 * appeared to succeed (valid id/plainTextToken returned) but never showed up
 * on subsequent authenticated requests.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $connection = 'mysql';
}
