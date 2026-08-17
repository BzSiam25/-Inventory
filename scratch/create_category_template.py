import os

pabx_path = r"C:\Users\User\asset\inventory\pabx.php"
template_path = r"C:\Users\User\asset\inventory\category_template.php"

with open(pabx_path, 'r', encoding='utf-8') as f:
    content = f.read()

# Replace file references
content = content.replace("pabx.php", "category_template.php")

# Replace custom column functions table references
content = content.replace("add_custom_column($pdo, 'pabx'", "add_custom_column($pdo, $table_name")
content = content.replace("drop_custom_column($pdo, 'pabx'", "drop_custom_column($pdo, $table_name")
content = content.replace("collect_custom_post($pdo, 'pabx')", "collect_custom_post($pdo, $table_name)")
content = content.replace("render_custom_entry_fields($pdo, 'pabx')", "render_custom_entry_fields($pdo, $table_name)")
content = content.replace("render_custom_view_th($pdo, 'pabx')", "render_custom_view_th($pdo, $table_name)")
content = content.replace("render_custom_view_td($pdo, 'pabx',", "render_custom_view_td($pdo, $table_name,")

# Update SQL table updates
content = content.replace("UPDATE pabx SET present_condition = 'Assigned'", "UPDATE `$table_name` SET present_condition = 'Assigned'")

# Update static PABX Machine category
content = content.replace("$item_name = 'PABX Machine';", """$item_name = '';
if ($category) {
    try {
        $stmt_cat = $pdo->prepare("SELECT name FROM categories WHERE slug = ? OR slug = ?");
        $stmt_cat->execute([$category, str_replace('_', '-', $category)]);
        $item_name = $stmt_cat->fetchColumn();
    } catch (Exception $e) {}
}
if (empty($item_name)) {
    $item_name = ucfirst(str_replace('_', ' ', $category));
}""")

# Update generic category initialization
content = content.replace("$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';", """$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
if (empty($category)) { $category = 'laptop'; }""")

# Replace inclusion of cfg_pabx.php with inline array
content = content.replace("$EDIT_COLUMNS = include __DIR__ . '/partials/cfg_pabx.php';", """$EDIT_COLUMNS = [
  ['label' => 'Company Code', 'key' => 'company_code', 'type' => 'ro'],
  ['label' => 'Unique Code', 'key' => 'unique_code', 'type' => 'ro'],
  ['label' => 'Serial No', 'key' => 'serial_no', 'type' => 'ro'],
  ['label' => 'Purbani Serial No', 'key' => 'purbani_serial_number', 'type' => 'ro'],
  ['label' => 'Item Name', 'key' => 'item_name', 'type' => 'text'],
  ['label' => 'Brand Model', 'key' => 'brand_model', 'type' => 'text'],
  ['label' => 'Specification', 'key' => 'specification', 'type' => 'text'],
  ['label' => 'PRD Serial Number', 'key' => 'prd_serial_number', 'type' => 'ro'],
  ['label' => 'Purchase From', 'key' => 'purchase_from', 'type' => 'text'],
  ['label' => 'Purchase Date', 'key' => 'purchase_date', 'type' => 'date'],
  ['label' => 'Warranty Period', 'key' => 'warranty_period', 'type' => 'text'],
  ['label' => 'Purchase For', 'key' => 'purchase_for', 'type' => 'text'],
  ['label' => 'Present Condition', 'key' => 'present_condition', 'type' => 'text'],
  ['label' => 'Installed Location', 'key' => 'installed_location', 'type' => 'text'],
  ['label' => 'Comments', 'key' => 'comments', 'type' => 'textarea'],
];""")

with open(template_path, 'w', encoding='utf-8') as f:
    f.write(content)

print("SUCCESS")
