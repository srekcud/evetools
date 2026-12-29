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

## Limit: array and object properties

API Platform does not read the array shapes written in the `@var` docblocks of the DTOs, so a property such as `/** @var list<array{...}> */ public array $bridges` is documented as an array of `string | null`. A handwritten type can be replaced by the generated one only when the resource properties are scalars or references to another resource. For the others, the property needs an explicit JSON schema on the PHP side first (`#[ApiProperty(jsonSchemaContext: [...])]`) before its handwritten type goes.
