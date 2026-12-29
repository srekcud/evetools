# Frontend API types

The frontend types of the API are generated from the OpenAPI document that API Platform exposes (`openapi-typescript`, dev dependency).

| File | Role |
|------|------|
| `frontend/openapi/openapi.json` | Snapshot of `bin/console api:openapi:export` |
| `frontend/src/types/api.generated.ts` | Types generated from the snapshot (`components['schemas']['PveExpense']`, `paths`, `operations`) |
| `frontend/scripts/apiTypes.mjs` | Generator, run by `npm --prefix frontend run types:generate` |

## After changing an ApiResource

```bash
docker compose exec app php bin/console api:openapi:export --output=frontend/openapi/openapi.json
npm --prefix frontend run types:generate
```

Commit both files. CI fails when either is stale:

- `tests/Integration/OpenApi/OpenApiSnapshotTest.php` compares the snapshot to the live export (job `Integration`).
- `frontend/tests/architecture/apiTypesUpToDate.spec.ts` compares `api.generated.ts` to what the snapshot generates (job `Frontend test`).

## Using the generated types

Use plain schema names (`PveExpense`), not the `.jsonld` variants: the frontend asks for `application/json`.

```ts
import type { components } from '@/types/api.generated'

export type Expense = components['schemas']['PveExpense']
```

## Array and object properties

API Platform 5.1 reads the array shapes written in the `@var` docblocks of the DTOs: `/** @var list<array{typeId: int, typeName: ?string}> */` gives a typed object in the schema, with its `required` keys. A property declared as `array<mixed>`, `array<string, mixed>`, `array{...}|array{}` or an array without a docblock stays untyped (`unknown[]`, `{ [key: string]: unknown }`).

For those, and for any property that needs an enum, declare the schema explicitly:

```php
#[ApiProperty(required: true, schema: ['type' => 'array', 'items' => self::LINE_SCHEMA])]
public array $lines = [];
```

- `jsonSchemaContext` is not read for the OpenAPI document (the exporter reads `openapiContext`); use `schema:`, it is merged in both versions.
- An explicit `schema:` replaces the docblock-derived one, it is not merged with it. Write the whole shape, enums included.
- A docblock literal union (`'build'|'buy'`) does not produce an enum; only an explicit schema does.
- `required: true` on a property is only true if the property is serialised when null. API Platform skips null properties by default: the resource declares `normalizationContext: ['skip_null_values' => false]` (a test per module checks it).
- An array keyed by ids (`array<int, X>`) is documented as a list; declare it as `'type' => 'object', 'additionalProperties' => X`.
- Shared shapes live in a final class of constants next to the resources (`PriceSourceSchema`, `StockpileSchema`, `AnalysisSchema`, `StructureSchema`, `SlotSchema`, `MarketSchema`, `BlueprintSchema`, `FactorySchema` for Industry). `deptrac` forbids `ApiResource` to read a `Service` constant: write the enum values in the schema.

Modules generated so far: PVE (expenses, loot sales), Intel, Industry (profit margin, batch scan, buy vs build, pivot advisor, stockpile status and import preview, structures and their import and export, corporation structures, blueprint library, slot tracker, sell markets, opportunities, factory stations and project stock, personal stock containers, user settings). The other Industry resources (blacklist, BPC prices, scanner favorites, stockpile targets, character skills, product search, projects) and Group Industry still use handwritten types.

After editing a schema, delete `var/cache/prod` of the worktree before `api:openapi:export`: a stale prod cache serves the previous attributes and the export silently misses the change.
