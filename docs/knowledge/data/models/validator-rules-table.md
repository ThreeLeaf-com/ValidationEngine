---
type: Database Table
title: v_validator_rules
description: Composite-key join table that links a validator to a rule and adds an order number and an active status.
resource: src/Models/ValidatorRule.php
tags: [database, eloquent, join-table, composite-key]
timestamp: 2026-12-23T17:56:51Z
---

# Schema

Table `v_validator_rules`. Model `ThreeLeaf\ValidationEngine\Models\ValidatorRule`.

| Column          | Type      | Notes                                                    |
| --------------- | --------- | -------------------------------------------------------- |
| `validator_id`  | UUID      | Composite primary key part 1. FK to `v_validators`.      |
| `rule_id`       | UUID      | Composite primary key part 2. FK to `v_rules`.           |
| `order_number`  | integer   | Default `1`. Position in the evaluation order.           |
| `active_status` | enum      | `Active` or `Inactive`. Default `Active`.                |
| `created_at`    | timestamp | Database default `useCurrent()`.                         |
| `updated_at`    | timestamp | Database default `useCurrent()`, `useCurrentOnUpdate()`. |

The primary key is `['validator_id', 'rule_id']`. Both foreign keys are declared
`onDelete('cascade')`.

Eloquent assumes a single scalar key, so this model uses the
[`HasCompositeKey`](/features/composite-key-models.md) trait to make save and
update target both columns.

## Relations

- `validator(): BelongsTo` — to `Validator` on `validator_id`
- `rule(): BelongsTo` — to `Rule` on `rule_id`

Both relations pass the same column name as local and foreign key, because the
join columns and the parent primary keys share their names.

## Fillable

`validator_id`, `rule_id`, `order_number`, `active_status`.

## Uniqueness

`ValidatorRuleRequest` enforces at the HTTP layer that `order_number` is unique
**within** one `validator_id`, and that a given `rule_id` appears at most once
per validator. The database does not enforce either rule; only the composite
primary key is enforced there. See
[Validator Rules Endpoints](/api/validator-rules-endpoints.md).

## Evaluation

| Relation                | Rows                | Use                          |
| ----------------------- | ------------------- | ---------------------------- |
| `Validator::rules()`    | Active only         | Evaluation                   |
| `Validator::allRules()` | Active and inactive | Management, `detach`, `sync` |

Both relations are in the order of `order_number`, and then `rule_id`. The second
column makes the order stable, because the database accepts equal order numbers. Both
load `order_number` and `active_status` into `$rule->pivot`. The pivot status is text,
so compare it with `ActiveStatus::ACTIVE->value`.

A pivot filter also applies to writes. On `rules()`, `detach()` and
`updateExistingPivot()` ignore an inactive row, and `attach()` and `sync()` fail for one
with a unique constraint error. The order breaks `chunkById()` and `lazyById()`: call
`reorder()` first. The API endpoints read this table directly, so they show every row.

A validator without an active row accepts nothing. See
[System Overview](/architecture/system-overview.md).

# Examples

```php
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;

ValidatorRule::create([
    'validator_id'  => $validator->validator_id,
    'rule_id'       => $rule->rule_id,
    'order_number'  => 1,
    'active_status' => 'Active',
]);
```

# Citations

- Verified 2026-09-04 against git HEAD — `src/Models/ValidatorRule.php` `$primaryKeys`, relations, fillable
- Verified 2026-09-04 against git HEAD — migration declares composite primary key and two cascading foreign keys
- Verified 2026-09-04 against git HEAD — `src/Http/Requests/ValidatorRuleRequest.php` uniqueness rules
- Verified 2026-12-23 against git HEAD — `tests/Feature/Services/RuleSelectionTest.php` tests the order, ties, inactive rules and validators without active rules
- `src/Traits/HasCompositeKey.php`
