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

API Platform 5.1 reads the array shapes written in the `@var` docblocks of the DTOs: `/** @var list<array{typeId: int, typeName: ?string}> */` gives a typed object in the schema, with its `required` keys. A handwritten type can be replaced by the generated one when the docblock describes the whole shape. A property declared as `array<mixed>`, or as an array without a docblock, still needs a precise docblock or an explicit JSON schema (`#[ApiProperty(jsonSchemaContext: [...])]`) first.
