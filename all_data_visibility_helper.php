<?php
// Only active returned-stock custody is hidden; reassigned devices become visible again.
function all_data_return_stock_exclusion(): string {
    return "`id` NOT IN (SELECT returned_id FROM (SELECT id AS returned_id FROM assets WHERE JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(custom_fields),custom_fields,'{}'),'$.return_stock.state')) IN ('available','repair')) AS active_return_stock)";
}
