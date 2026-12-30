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

- The method is `ApiProperty(schema: ...)`: it is merged into both the JSON schema and the OpenAPI document (`jsonSchemaContext` is not read by the OpenAPI exporter, so it is not used).
- An explicit `schema:` replaces the docblock-derived one, it is not merged with it. Write the whole shape, enums included.
- A docblock literal union (`'build'|'buy'`) does not produce an enum; only an explicit schema does.
- `required: true` on a property is only true if the property is serialised when null. API Platform skips null properties by default: the resource declares `normalizationContext: ['skip_null_values' => false]` (a test per module checks it).
- An array keyed by ids (`array<int, X>`) is documented as a list; declare it as `'type' => 'object', 'additionalProperties' => X`.
- Shared shapes live in a final class of constants next to the resources (`PriceSourceSchema`, `StockpileSchema`, `AnalysisSchema`, `StructureSchema`, `SlotSchema`, `MarketSchema`, `BlueprintSchema`, `FactorySchema`, `BlacklistSchema`, `CharacterSkillSchema` for Industry, `ProjectSchema`, `ProjectViewSchema`, `ProjectPlanSchema`, `ProjectLedgerSchema` and `ProjectOperationSchema` for the Project resources, `SkillGainsSchema` for Me). `deptrac` forbids `ApiResource` to read a `Service` constant: write the enum values in the schema.

Modules generated so far: PVE (expenses, loot sales), Intel, Industry (profit margin, batch scan, buy vs build, pivot advisor, stockpile status, import preview and targets, structures and their import and export, corporation structures, blueprint library, slot tracker, sell markets, opportunities, factory stations and project stock, personal stock containers, user settings, blacklist, BPC prices, scanner favorites, character skills and their sync, product search, manufacturable type, skill gains, action queue, workshop projects). Group Industry, so far: the plan and cockpit reads of a project (material sourcing, mineral plan, reaction steps, production chain, research, invention, structure health, purchases to deliver, activity, references, cockpit, sell orders) and the plan itself (bill of materials with its job matches, purchases, reservations and pending contributions, job matching result, courier, planning, work stations, sourcing decisions, station quantities, transport legs, plan reads). Then the project itself and its templates, members, contributions (with the unclaimed stock allocation and the material value preview), sales (with the sale suggestions, the recorded batch and the contract suggestions), the distribution, the sell forecast, the settlement and the surplus. Last, the operational reads and writes of a project: project containers (readings, stations, verification), the intermediate stock and T2 blueprint copy proposals, the T2 blueprints to provide, placed actions, line blueprints and their candidates, line reservations, station transfers, station access, jobs sync, the overview, the setup, line rental rates and suggestions, purchases and purchase suggestions, available and unassigned jobs, the wallet refresh, the line marks, sourcing markets and mineral plan choices. With them, every Industry and Group Industry response type of the frontend is generated.

What stays handwritten on purpose:

- Request bodies (`CreateGroupProjectInput`, `SubmitContributionInput`, `RecordSaleInput`, `DeclareStationTransferInput` and the other `*Input` types): the input DTOs declare their fields as `mixed` and validate them with constraints, so the generated input schemas carry no usable types. Only the array properties that were left as `{}` (`ImportStructureListInput.entries`, `RecordSalesFromWalletTransactionsInput.transactions`, `DeclareStationTransferInput` fields and lines) are documented.
- `CharacterLocationRead` (`/me/characters/locations`) and `CorporationAssetsRefresh`, which belong to other modules.
- `ProjectActivity` events carry a free `data` object whose keys depend on the event kind.
- Reasons that several services propagate (`unknownReason` of the stock proposals, the container verification and readings, `flowReason` of the overview, the transfer reasons) are documented as nullable strings, not enums: the emitters are not one closed set.

An enum that exists as a PHP enum (`App\Enum\…`) is written as literals in the schema and compared to `Enum::cases()` by the schema test, so the two cannot drift apart. A nullable enum lists `null` among its values (`'type' => ['string', 'null'], 'enum' => ['a', 'b', null]`).

After editing a schema, delete `var/cache/prod` of the worktree before `api:openapi:export`: a stale prod cache serves the previous attributes and the export silently misses the change.
