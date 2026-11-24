# ACAS Farms update: wiring (routes, menu, types, patches)

Nothing here has been run. Back up the database and the project first.

## 1. Routes (`routes/web.php`, inside your existing `{company:slug}` group)
Names are relative to the `company.` prefix your group already adds.

```php
use App\Http\Controllers\{DeliveryPageController, ReportPageController, GroupPageController};

Route::post('orders/{order}/cancel', [OrderPageController::class, 'cancel'])->name('orders.cancel');

Route::get('deliveries', [DeliveryPageController::class, 'index'])->name('deliveries.index');
Route::put('deliveries/{delivery}', [DeliveryPageController::class, 'update'])->name('deliveries.update');

Route::get('reports', [ReportPageController::class, 'index'])->name('reports.index');

Route::middleware('role:company_admin')->group(function () {
    Route::get('group', [GroupPageController::class, 'index'])->name('group.index');
});
```
Put `orders/{order}/cancel` next to your other order routes.
If your `company.dashboard` route has a different name, edit the link in `group-index.blade.php`.

## 2. New company types (rice, poultry, fishing, plantation)
1. `Company.php`: apply `Company-additions.txt`.
2. `StoreCompanyRequest`: add `rice, poultry, fishing, plantation` to the allowed types, and
   `'parent_id' => ['nullable', 'exists:companies,id']`.
3. `super-admin/companies.blade.php`: add the four types to the type dropdown, plus a
   "Parent company" select (list of companies, blank = none).
4. `CompanyPageController` store/update: include `parent_id` in what is saved.
5. `themes.css`: add `body.theme-rice`, `body.theme-poultry`, `body.theme-fishing`,
   `body.theme-plantation` with your `--brand-green` / `--brand-green-dark` values.
6. Create the parent (existing ACAS Farms LTD), then create the four units as new companies
   with Parent = ACAS Farms LTD.
7. Guards: in CropCycle / Livestock / Engagement controllers, extend `ALLOWED_TYPES`:
   - crop cycles: add `rice`, `plantation`
   - livestock: add `poultry`, `fishing`
   - engagements: add all four if you want them there

## 3. Menu (`config/menus.php`, company menu)
```php
['label' => 'Deliveries', 'icon' => 'bi-truck', 'route' => 'company.deliveries.index', 'excludeTypes' => ['hotel']],
['label' => 'Reports',    'icon' => 'bi-graph-up', 'route' => 'company.reports.index'],
['label' => 'Group units','icon' => 'bi-diagram-3', 'route' => 'company.group.index', 'adminOnly' => true, 'types' => ['farms']],
```
Show your existing Stock item for `rice, poultry, fishing, plantation` (add them to its `types`).
"Group units" is only useful on the parent (type `farms`); a non-parent will 404 on it.

## 4. Contacts (customers): patch your Contacts view + request
New columns: `customer_type` (individual/corporate), `contact_person`, `location`.
- Request rules: `'customer_type' => ['nullable','in:individual,corporate']`, `'contact_person' => ['nullable','string','max:255']`, `'location' => ['nullable','string','max:255']`
- View: add a Type select, a Contact person input (corporate only) and a Location input to the modal,
  and the same keys to the edit payload.
- Make sure the controller passes them through (`Contact::$fillable` already has them).

## 5. Products
New columns: `unit`, `purchase_price`, `location`, `supplier_contact_id`.
- Rules: `'unit' => ['nullable','string','max:30']`, `'purchase_price' => ['nullable','numeric','min:0']`, `'location' => ['nullable','string','max:255']`, `'supplier_contact_id' => ['nullable','exists:contacts,id']` (and check it belongs to the company in the controller).
- View: Unit input with datalist (kg, bird, crate, bag, litre, piece), Purchase price, Location, Supplier select.
- Poultry: create TWO products (e.g. "Broiler - per bird", unit bird; "Broiler - per kg", unit kg). Eggs: unit crate. Fish: unit kg.

## 6. Stock lots page
Quantities are now decimals and lots have `unit_cost`. In your stock page: quantity input `step="0.01"`, add a Unit cost input, show the product's unit next to quantities. Validation: `numeric|min:0.01` for quantity, `nullable|numeric|min:0` for `unit_cost`.

## 7. Deploy order
1. Back up DB and files.
2. Copy files per the table in the message; edit Company.php by hand.
3. `php artisan migrate` (000038 through 000044). Migration 39 changes column types; needs `doctrine/dbal` only on old Laravel, not on 13.
4. `php artisan storage:link` (if not done), then clear caches (use artisan-clear.php).
5. Log in as super admin, create the four units, then fill Settings > Terms and conditions per unit.

---
## Update: files added after the first batch (sections 4 to 6 above are now done for you)

| File | Goes to |
|---|---|
| `contacts-index.blade.php` | `resources/views/company/contacts/index.blade.php` (your view with customer kind, contact person, location, Profile button) |
| `contacts-show.blade.php` | `resources/views/company/contacts/show.blade.php` (new customer profile) |
| `ContactPageController.php` | `app/Http/Controllers/` (your working one + `show()`) |
| `StoreContactRequest.php` | `app/Http/Requests/` (check your old one for extra rules first) |
| `products-index.blade.php` | `resources/views/company/products/index.blade.php` |
| `StockLotPageController.php`, `StoreStockLotRequest.php` | `app/Http/Controllers/`, `app/Http/Requests/` (replace) |
| `stock-lots-index.blade.php` | `resources/views/company/stock-lots/index.blade.php` (replace) |

Extra route (inside the company group, with the other contacts routes):
```php
Route::get('contacts/{contact}', [ContactPageController::class, 'show'])->name('contacts.show');
```
Put it AFTER any `contacts/...` route with a fixed word (none today), otherwise it can swallow them.

Products: I never saw your ProductPageController or its request, so two edits are yours to make.
1. Request rules, add:
```php
'unit' => ['nullable', 'string', 'max:30'],
'purchase_price' => ['nullable', 'numeric', 'min:0'],
'location' => ['nullable', 'string', 'max:255'],
'supplier_contact_id' => ['nullable', 'exists:contacts,id'],
```
2. Controller `index()`, pass the list the new view uses:
```php
'suppliers' => \App\Models\Contact::where('company_id', $company->id)->where('type', 'vendor')->orderBy('name')->get(['id', 'name']),
```
Also, if your store/update lists fields by hand instead of `$request->validated()`, add the four new ones there.

---
## Phase 4: farm production into stock

| File | Goes to |
|---|---|
| `2026_01_01_000045_add_source_links_to_stock_lots.php` | `database/migrations/` (run after 000044) |
| `StockLot.php` | `app/Models/` (replace; adds the two link columns) |
| `FarmStockPageController.php` | `app/Http/Controllers/` (new) |
| `CropCyclePageController.php`, `LivestockBatchPageController.php` | `app/Http/Controllers/` (replace; allowed types widened, product list passed to the view) |
| `crop-cycles-index.blade.php` | `resources/views/company/crop-cycles/index.blade.php` (replace; "Add to stock" button and dialog) |
| `livestock-batches-index.blade.php` | `resources/views/company/livestock-batches/index.blade.php` (replace; "Move to stock" button and dialog) |

Routes (inside the company group):
```php
Route::post('crop-cycles/{crop_cycle}/to-stock', [FarmStockPageController::class, 'fromCropCycle'])->name('crop-cycles.to-stock');
Route::post('livestock-batches/{livestock_batch}/to-stock', [FarmStockPageController::class, 'fromLivestockBatch'])->name('livestock-batches.to-stock');
```
Menu: show "Crop cycles" for `rice, plantation`, "Livestock batches" for `poultry, fishing`, and "Stock" for all four (all in section 3).

How it works
- Rice / Plantation: mark a crop cycle harvested with its yield, click "Add to stock", pick a product (e.g. "Paddy rice", unit kg). One lot is created, once per cycle.
- Poultry / Fishing: on a batch click "Move to stock", enter the head count leaving the batch and the quantity in the product's unit (200 birds → 200 bird, or 500 fish → 740 kg). The batch count goes down; when it reaches 0 the batch becomes "sold".
- Feed and other inputs: create them as products and record them on the Stock page like any other lot.

Still NOT built: purchases and processing (raw to processed rice). Waiting on ACAS for the missing section 2.
