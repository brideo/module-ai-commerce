# UpturnStudio AI Commerce

Product feeds for AI shopping surfaces, starting with the OpenAI product feed
(the file ChatGPT shopping reads). Choose which products go in, map every
field of the feed to a product attribute, a category attribute, typed text, a
template or a built-in value, and publish the file at a private URL that
OpenAI fetches on a schedule.

## What it does

| Feature | |
|---|---|
| **Every OpenAI feed field** | All 53 fields of the OpenAI product feed schema, with their types, allowed values and required flags. Values are checked before they are written: money becomes `79.99 USD`, GTINs need a valid check digit, enums must use an allowed value, and anything that does not fit is left out rather than sent wrong. |
| **Flexible mapping** | Each field takes a typed value (fields that are the same for every item, such as `condition` or `return_policy`), a product attribute, a category attribute read from the product's deepest category, a `{{attribute}}` template, or a built-in source (URL, images, price with tax, availability, variants, reviews, store details). Variants can prefer their configurable parent's value. |
| **Variants** | Configurable products are listed as their variants, grouped by `group_id`, with `variant_dict` built from the configurable options and a URL that preselects the variant. |
| **Map with AI** | Suggests a mapping from the store's attributes, using the `UpturnStudio_Ai` SDK. See below for what it can see and do. |
| **Generation** | Cron, a message queue and a CLI command write JSON Lines or CSV, streamed through a temporary file so the published file is never half-written. Items missing a required field are left out and counted per field. |

## Install

```bash
composer require upturnstudio/module-ai-commerce
bin/magento module:enable UpturnStudio_AiCommerce
bin/magento setup:upgrade
```

It needs `upturnstudio/magento-ai` with a provider configured under
**Stores > Configuration > UpturnStudio > AI** for "Map with AI". Everything
else works without it.

## Using it

1. **Marketing > AI Commerce > OpenAI Product Feeds > Add Feed.** Pick the
   store view, format and product filters. A new feed starts with a sensible
   mapping for every required field.
2. Adjust the **Field Mapping**, or click **Map with AI** on a saved feed.
3. **Generate Now**, then check the **Last Message** column for items that
   were left out and why.
4. In the OpenAI merchant portal, set the feed's **URL** as a hosted feed.
   The URL contains an unguessable token; changing the token in the feed
   form retires the old link.

CLI:

```bash
bin/magento upturnstudio:ai-commerce:generate [--feed-id=ID]
bin/magento upturnstudio:ai-commerce:preview <feed-id> <sku>   # one item as the feed would write it, or why it is left out
```

## Map with AI: what the model can see and do

The model gets four read-only tools, all bound to the feed's store view. It
cannot pick another store, and the tools cannot write anything.

| Tool | Returns |
|---|---|
| `list_product_attributes` | Codes, labels and input types of product attributes shown in the admin |
| `list_category_attributes` | Codes and labels of content category attributes |
| `sample_attribute_values` | Up to 3 values (120 characters each) of up to 15 attributes, from up to 60 enabled products or active categories |
| `get_store_context` | Store name, home page URL, country, currency and weight unit |

Limits:

- 30 tool calls and 16 steps per run, a 120-second timeout, and one run per feed at a time.
- Turn sample values off, or withhold attributes (`cost` by default), under
  **Stores > Configuration > UpturnStudio > AI Commerce > Map with AI**.
- It never sees customers, orders, prices or configuration.
- Every suggested row passes the same validation as a row typed into the form.
- The model may type a value only for `brand` and `seller_name`. It cannot set
  return policies, shipping charges, eligibility flags or URLs.
- Suggestions are shown in the form with the reason for each, and rows that
  were turned down are listed. Nothing is saved until the admin clicks
  **Save**.
- The button needs the **AI Commerce > Map with AI** ACL permission as well
  as **Feeds**.

## Configuration

**Stores > Configuration > UpturnStudio > AI Commerce**

| Setting | Default | |
|---|---|---|
| Feed Generation > Batch Size | 500 | Products loaded per batch |
| Map with AI > Share Sample Values | Yes | Send a few example values so the model can tell what an attribute holds |
| Map with AI > Never Share Values Of | `cost` | Attribute codes never sampled |

The store's name and country come from **General > Store Information**, and
the weight unit from **General > Locale Options**.

## Tests

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist --no-extensions app/code/UpturnStudio/AiCommerce/Test/Unit
```

## License

MIT
