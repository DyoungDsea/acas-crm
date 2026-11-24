# ACAS Farms go-live checklist (Phase 6)

Do this on a COPY of the live site first, then repeat on live.

## A. Before touching anything
- [ ] Database backup downloaded and a copy of the project folder.
- [ ] `php artisan migrate:status` shows 000034 to 000038 already applied.

## B. Deploy
- [ ] Copy files per `WIRING.md` (models, controllers, requests, views, middleware, scope).
- [ ] Edit `Company.php` by hand (`Company-additions.txt`).
- [ ] Add routes, menu items and the four company types (WIRING sections 1 to 3).
- [ ] Add the Products request rules and `suppliers` list (WIRING, bottom of the update section).
- [ ] Upload the files, then run migrations 000039 to 000045.
- [ ] `php artisan storage:link` if the letterhead images do not show.
- [ ] Clear caches (artisan-clear.php).

## C. Create the units
- [ ] Existing ACAS Farms LTD stays as the parent. Its current crop cycles, livestock, engagements and orders STAY on it (nothing is moved).
- [ ] Super admin: create Rice, Poultry, Fishing, Plantation as new companies, type set, Parent = ACAS Farms LTD.
- [ ] Create a company_admin user for each unit; one company_admin on the parent for the group view.
- [ ] Per unit, Settings: upload letterhead, set default due days, paste the ACAS terms and conditions (waiting on ACAS wording).

## D. Load opening data (per unit)
1. Fill a copy of `opening-stock-template.csv` (one per unit).
2. Copy `ImportOpeningStock.php` to `app/Console/Commands/`.
3. Dry run: `php artisan farms:import-stock <unit-slug> opening-stock.csv --dry-run`
4. Real run, ONCE: same command without `--dry-run`.
5. Check the unit's Products and Stock pages.
(No terminal on the server? Say so and I will give a browser-run script like artisan-clear.php.)

## E. Test one full sale per unit
For each unit, in order:
- [ ] New customer from the order form (try one individual, one corporate).
- [ ] Order with a decimal quantity (kg), a discount and a due date.
- [ ] Stock dropped by the right amount.
- [ ] Invoice prints with letterhead and terms.
- [ ] Part payment, then the rest: receipt prints, status becomes paid.
- [ ] Void a payment: order goes back to partially paid / unpaid.
- [ ] Cancel an unpaid order: stock returns, delivery shows cancelled.
- [ ] Delivery moved through every stage, proof photo uploaded; collection order too.
- [ ] Customer profile shows the right totals.
- [ ] Reports page matches what you just did.
- [ ] Parent login: Group units page and consolidated report include the unit.
- [ ] Log in as a staff user of one unit: cannot open another unit's URL (expect 403/404).

## F. Open items before real use
- [ ] ACAS answers PDF section 2 (purchases / processing); not built.
- [ ] ACAS supplies terms and conditions wording.
- [ ] Decide whether old ACAS Farms records should later move to a unit.
