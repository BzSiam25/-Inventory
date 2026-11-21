# Per-device receiving specifications

Receive delivery uses category-specific Add Asset field keys from asset_spec_schema.php. Field names and labels are read from the category Add Asset form markup, so receiving uses the same available specification controls.
Each hardware serial has its own specification inputs. Copy first device specifications to all
copies values only; serials stay independent. Individual values remain editable afterwards.

The receipt validates the product/category on the server, allowed field names, sizes and one
specification object per received unit. The existing receiving transaction creates one stock
row per serial, with brand_model, a readable specification summary and specification_data
(JSON in a nullable LONGTEXT column). No new table is introduced. The existing schema
initializer adds the column non-destructively before receiving transactions.

get_stock_in_assets.php returns the structured values for the selected stock ID. The Add Asset
form applies them by exact field key, including empty values, without text inference. Legacy
stock rows without structured values continue through the existing free-text parser; missing
historical structured values cannot be reconstructed with guaranteed accuracy.

Checks: tests/requisition_invoices_integration.php (rollback fixtures),
tests/due_shared_invoices_ui.cjs and tests/stock_model_options_ui.cjs.
