# Inventory admin API guide

This is the current guide for the inventory admin site's API. The site serves it live, so it always matches the API.

- API base URL: `{!! $baseUrl !!}`, also available as `$ADMIN_API_URL`
- Admin site: `{!! $siteUrl !!}`

## Keep the installed skill current

The current version of the installed `admin-api` skill file is **{{ $skillVersion }}**. If the SKILL.md that sent you here shows an older `skill-version` (or none), tell the user it's out of date and offer to update it:

```bash
curl -sf -H "Authorization: Bearer $ADMIN_API_TOKEN" "$ADMIN_API_URL/claude/skill" -o ~/.claude/skills/admin-api/SKILL.md
```

## Calling the API

Every request needs the user's token, which is in the `ADMIN_API_TOKEN` environment variable:

```bash
curl -s -H "Authorization: Bearer $ADMIN_API_TOKEN" "$ADMIN_API_URL/items?search=WF-003-116"
```

- Always reference the token as `$ADMIN_API_TOKEN`. Never print it, echo it, or write it into files or messages.
- If you get a 401, the token was revoked or replaced. Tell the user to create a new one under **API access** on their Profile page ({!! $siteUrl !!}/admin/profile) and paste the setup instructions it shows into Claude Code.
- URL-encode query values (`Show Room` → `Show%20Room`), or use `curl -G --data-urlencode "status=Show Room" ...`.
- Responses can be large. Pipe them through `jq` (or `python3 -m json.tool`) and pick out the fields you need.
- If you're unsure what the user can access, call `GET /me` first. The token has exactly the permissions of the user's account. `token.abilities` includes `write` only if the token is allowed to make changes.

Errors are JSON `{"message": "..."}`:

| Code | Meaning |
| --- | --- |
| 401 | Token missing, wrong, or revoked |
| 403 | The user's account lacks permission for that endpoint, the account is inactive, or (on a change) the token is look-up only |
| 404 | No record with that ID |
| 422 | Invalid filter or field value; `errors` says which field and why |
| 429 | Rate limit (60 requests per minute); wait, then retry |

## Pagination

List endpoints return `{"data": [...], "links": {...}, "meta": {...}}`. Useful `meta` fields: `total`, `current_page`, `last_page`, `per_page`.

- `per_page` defaults to 50 and is capped at 200. Use `page` to step through, or follow `links.next` until it is `null`.
- Check `meta.total` before fetching every page of a large list.
- `/categories`, `/brands`, `/statuses` and `/locations` return everything at once as `{"data": [...]}`.

## How the data fits together

- **Truck**: one truckload of inventory, named like `WF-003` or `PCMH-002`. Every item belongs to one truck.
- **Item**: a single physical unit, either an appliance or furniture.
  - `unit_label` is the truck name plus a number, like `WF-003-116`.
  - Sticker QR codes encode the item `id`.
  - `type` (`appliance` / `furniture`) comes from the item's category.
- **Model**: a catalog product model (`model_number`), shared by many items. An item points at its model via `model.id`.
- **Status**: the item's place in the workflow, such as Triage, Testing, Repair, Cleaning, Ready, Show Room, Sold, Demanufacture or Scrap.
  - Get the real list from `/statuses`.
  - Items with no status are reported as `Triage`.
- **Money**: plain numbers in dollars.
  - `our_cost` is what we paid ("Our Cost" in the admin). It's calculated, not entered, from the truck's `cost_method`:
    - `spread`: the truck's `cost_of_truck` is split across its items by MSRP share, so adding, removing or moving an item, or changing an MSRP, shifts `our_cost` on the other items on that truck.
    - `fixed_percent`: each item's `our_cost` is the truck's `cost_percent` of its own MSRP.
  - `parts_cost` is the cost of parts added to the item.
  - `total_cost` = `our_cost` + `parts_cost`.
  - The rest are `msrp` and `sold_price`.
- **Links**: every record has a `url` to its admin page. Give that link to the user when you refer to a record.
- **Matching and data quality**: text filters are case-insensitive. Data is typed by hand and is not perfectly consistent; for example, brands `Whirlpool` and `WHIRLPOOL` both exist. Match loosely, and say so when near-duplicates matter.

## Looking things up

These endpoints are `GET`. Paths are relative to the API base URL.

### `/me`
The current user: name, roles, permissions, and info about this token.

### `/trucks` (needs trucks.view)

**Filters:**
- `search`: name contains
- `status`: truck status (`active`, `inactive`, `breakdown`)
- `item_status`: only trucks that have items in these statuses (comma-separated)
- `sort`: `id`, `name`, `arrival_date` or `created_at`
- `direction`: `asc` or `desc`

The default order is newest first.

**Fields:**
- `id`, `name`, `status`, `arrival_date`, `notes`, `url`
- `units_on_truck`, `cost_of_truck`, `shipping_cost`
- `cost_method` (`spread` or `fixed_percent`) and `cost_percent` (the % of MSRP for `fixed_percent`, otherwise null)
- `item_count`, and `status_counts` as `{status: count}`
- `total_msrp`, `total_our_cost`
- `revenue_to_date`: sum of sold prices

### `/trucks/{id}`
One truck with the same fields. To list its items, use `/items?truck_id={id}`.

### `/items` (needs inventory.view)
Covers items on trucks that haven't been deleted.

**Filters:**
- `search`: contains-match on serial, unit label, product name, brand, location and model number. A plain number also matches the item `id`.
- `status`: one or more statuses, comma-separated (for example `status=Ready,Show%20Room`). `Triage` includes items with no status.
- `type`: `appliance` or `furniture`
- `truck_id`, `category_id`, `model_id`
- `model_number`, `serial_number`, `unit_label`: exact match, ignoring case
- `brand`, `subcategory`, `location`: contains
- `created_from`, `created_to`: date the item was added (`YYYY-MM-DD`)
- `sort`: `id`, `created_at`, `updated_at`, `unit_label`, `status`, `sold_at`, `our_cost` or `msrp`. Use with `direction`.

**Fields:**
- Identity: `id`, `unit_label`, `type`, `serial_number`, `url`
- Where it is: `status`, `location`, `truck {id, name}`
- What it is: `category {id, name, type}`, `subcategory`, `model {id, model_number}`, `brand`, `product_name`, `quantity`, `receiving_condition`, `fuel_type`
- Money: `msrp`, `our_cost`, `parts_cost`, `total_cost`
- Sale: `sold_price`, `sold_by`, `sold_at`
- Returns: `original_order_number`, `return_reason`, `return_problems`
- Other: `photo_count`, `assembled_at` and `assembled_by` (furniture only), `created_at`, `updated_at`

### `/items/{id}`
One item with two extra lists:
- `parts`: parts put on the item, with `part_number`, `description`, `cost` and `added_by`
- `status_history`: newest first, with `status`, `notes`, `changed_by` and `changed_at`

### `/models` (needs models.view)

**Filters:**
- `search`: model number, product name or brand contains
- `model_number`: exact match
- `brand`: contains
- `category_id`, `type`
- `sort`: `id`, `model_number`, `brand` or `created_at`

**Fields:** `id`, `model_number`, `product_name`, `brand`, `msrp`, `variations`, `category`, `parts_count`, `url`.

### `/models/{id}`
One model, plus the catalog parts linked to it.

### `/categories`
Active categories, each with its `subcategories`. Optional filters: `type`, and `include_inactive=1`.

### `/brands`
Active brands. Optional filters: `search`, `include_inactive=1`.

### `/statuses`
The status catalog in workflow order. Optional filter: `include_archived=1`.

Fields:
- `name`, `color`, `is_system`, `archived`
- `item_count`: items currently in this status
- `auto_location`: where an item is moved automatically when it enters this status

### `/locations`
Floor locations, with `name`, `item_count` and `in_catalog`. `in_catalog: false` means a free-text label typed on items that isn't a managed location.

### `/parts` (needs parts.view)

**Filters:**
- `search`: part number, name, cross reference, or compatible model number
- `part_number`: exact
- `model_id`, or `model_number` (exact): parts compatible with that model
- `in_stock`: `1` or `0`
- `sort`: `id`, `part_number`, `total_stock` or `updated_at`

**Fields:** `id`, `part_number`, `product_name`, `make`, `item`, `total_stock`, `retail_price`, `your_price`, `cross_reference`, and `compatible_models` as `[{id, model_number}]`.

### `/sales` (needs sales.view)
Sold items, in the same shape as `/items`. The response also includes `summary` {`sold_count`, `sold_total`, `cost_total` (sum of `our_cost`), `profit`}, covering **everything matching the filters**, not just the current page.

**Filters:**
- `sold_from`, `sold_to`: `YYYY-MM-DD`. The sale date is `sold_at`, or the last update for old records that have none.
- `search`, `type`, `truck_id`, `sold_by`
- `sort`: `sold_at`, `sold_price` or `id`

### `/custom-sales` (needs sales.view)
Sales of things that were never in inventory (entered by model and serial only). It has the same `summary` and the filters `sold_from`, `sold_to` and `search`.

Full sales for a period = `/sales` summary + `/custom-sales` summary. The admin dashboard counts it the same way.

## Recipes

**Find an item from a sticker, label or serial:** call `/items?search=<value>`. If there is exactly one match, get the details from `/items/{id}`.

**What's left on a truck:** `/trucks?search=<name>` gives the id and `status_counts`. Then call `/items?truck_id=<id>&status=Testing` (or whichever statuses).

**Sales for a month:** call `/sales?sold_from=YYYY-MM-01&sold_to=YYYY-MM-DD&per_page=1` and read `summary`. Do the same with `/custom-sales` and add the two together.

**Adding a truckload of items:** for a handful of items, add them directly with `POST /trucks/{id}/items` (see Making changes). For a large batch, a CSV for the admin's Import button is usually better, because the user gets to review every row on screen before anything is saved. Ask the user which they prefer. Either way, do the lookups below first.

**Preparing a truck import CSV** (the admin's Import button on a truck page). Look things up first so the CSV reuses what already exists:

- **Truck:** `/trucks?search=<name>`.
- **Next unit number:** `/items?truck_id=<id>&sort=unit_label&direction=desc&per_page=1` gives the highest unit label. Labels are `{truck name}-{###}`, for example `WF-003-190`.
- **Category and subcategory:** use exact names from `/categories?type=appliance` or `/categories?type=furniture`. Don't invent new ones unless the user agrees.
- **Models:** check each model number with `/models?model_number=<value>`. When a model exists, reuse its `brand`, `product_name` and `msrp` so they stay consistent.
- **Duplicates:** check serials with `/items?serial_number=<value>`.
- **Statuses:** a `status` column must use a name from `/statuses`.

CSV columns, in the same format as the truck page's Export:

`Unit Label, Category, Sub-Category, Brand, Model #, Product Name, Quantity, Our Cost, Serial #, Receiving Condition, MSRP, Fuel Type, Status`

- Receiving Condition is `A-Grade`, `B-Grade`, `C-Grade` or `D-Grade`.
- A row whose Unit Label (or, without one, Serial #) matches an existing item on that truck **updates** that item instead of adding a new one.
- Model # may be blank. Don't make up model numbers or serials: if a label can't be read, leave the field blank and list those rows for the user to check.
- MSRP is required on every row. Our Cost is ignored on import: after the import, the truck's cost method re-prices every item on it. Leave it blank.
- There is no notes column. Ask the user before adding condition notes to Product Name, because Product Name shows everywhere in the admin.

## Making changes

Changes need a token created with **Allow changes**. A look-up-only token gets a 403 that says so; tell the user to create a new token on their Profile page if they want Claude to make changes. Each change also needs the same permission as doing it in the admin.

Every change is saved under the user's name and marked **via API** (with the token's name) in the item's status history and the admin's User Actions log, so people can tell it apart from changes made by hand.

**Rules for making changes:**
- **Confirm first.** Before any change, tell the user exactly what will change: which items (unit label and link), and the old and new values. Wait for a clear yes. For more than a few items, show the full list before starting.
- **Look before you write.** Fetch the item first and check that it's the one the user means, especially when you found it by search.
- **One step at a time on failure.** If a change returns 422, read `errors`, fix the request or ask the user. Don't retry blindly. If part of a batch fails, stop and report what did and didn't change.
- **Report back.** Afterwards, summarize what changed, with links.
- Things this API can't do (deleting, photos, adding parts to an item, moving an item to another truck, editing trucks or models): tell the user to do it in the admin, linking the record's `url`.

Send changes as JSON:

```bash
curl -s -X PATCH -H "Authorization: Bearer $ADMIN_API_TOKEN" -H "Content-Type: application/json" \
  "$ADMIN_API_URL/items/2264/status" -d '{"status": "Show Room", "notes": "Moved to the floor"}'
```

Changes that act on one item return the updated item, in the same shape as `GET /items/{id}`.

### POST `/trucks/{id}/items` (needs appliance.create)
Add one item to a truck. Its unit label is assigned automatically (the truck's next number), and its model is matched or created from `model_number` + `msrp`, the same as the admin form.

- `category` (required): an exact category name from `/categories`. A new name creates a category only if the user has category.create; send `item_type` (`appliance` / `furniture`) with it.
- `brand` (required), `receiving_condition` (required: `A-Grade`, `B-Grade`, `C-Grade` or `D-Grade`)
- `model_number`, `serial_number`: required for appliances, optional for furniture
- `msrp`, `product_name`, `subcategory`, `fuel_type` (Ranges and Dryers only)
- `original_order_number`, `return_reason`, `return_problems`
- `status`: optional starting status (not Sold). Without it the item starts in Triage.

Returns 201 with the new item.

### PATCH `/items/{id}` (needs appliance.edit)
Edit an item's details. Send only the fields to change, using the same fields as adding an item (except `status`). Existing gaps on the item (for example no receiving condition) don't block an edit; a field you send is validated like the admin form.

- An item can't switch between appliance and furniture.
- Changing `model_number` or `msrp` re-matches the model (and may create one), and recalculates `our_cost` across the truck with its cost method.
- Status, location, sale details, unit label and cost each have their own endpoint or can't be set; sending them returns a 422 pointing to the right place.

### PATCH `/items/{id}/status` (needs appliance.edit)
- `status` (required): a name from `/statuses`, but not `Sold` (use `/sell`)
- `notes`, `parts_ordered` (true/false)

Some statuses move the item automatically (see `auto_location` in `/statuses`).

### PATCH `/items/{id}/location` (needs appliance.edit)
- `location` (required, may be `null` to clear): free text. Prefer an existing name from `/locations`.

### POST `/items/{id}/sell` (needs sales.create)
Mark an item sold by the user, right now. This is the same as Sales Tracking, so it counts in the dashboard's sales.

- `sold_price` (required)

Returns 422 if the item is already sold.

### PATCH `/items/{id}/sale` (needs sales.edit or appliance.edit)
Correct a sold item's sale.

- `sold_price` (required)
- `sold_by` (defaults to the current seller)
- `sold_at` (`YYYY-MM-DD` or a date-time)

### POST `/custom-sales` (needs sales.create)
Record a sale of something that was never in inventory.

- `model_number`, `serial_number`, `sold_price`, `estimated_cost` (all required)

### POST `/models` (needs models.create)
Add a catalog model. Check `/models?model_number=` first; the same number can exist only with a different MSRP.

- `model_number`, `item_type` (`appliance` / `furniture`) and `category_id` (a category of that type) are required
- `product_name`, `brand`, `msrp`

### POST `/models/{id}/furniture-actions` (needs appliance.edit)
The furniture model page's quick actions, by count. Units are picked oldest-received first, after any listed in `unit_ids`.

- `action` (required): `sell`, `status`, `assemble`, `location` or `add`
- `count` (required, 1–1000): how many units
- `unit_ids`: specific units to use first
- `status`: required for `status` and `add` (not Sold)
- `sold_price`: required for `sell` (per unit)
- `location`: for `location`
- `truck_id`: required for `add` (must be an active truck)
- `notes`
- `override`: `true` lets the action use units outside the usual rule (for example selling units that aren't Ready or in the Show Room) once eligible ones run out. Only use it when the user asks.

Returns `{action, count, overridden_unit_ids, data: [the affected items]}`. A 422 explains when there aren't enough eligible units.
