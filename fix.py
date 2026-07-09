import sys

file_path = 'C:/Users/User/asset/inventory/list.php'
with open(file_path, 'r', encoding='utf-8') as f:
    content = f.read()

# Fix PHP Block
php_block_start = content.find("if ($action == 'entry') {")
php_block_end = content.find("?>\n\n<!DOCTYPE html>")
if php_block_start != -1 and php_block_end != -1:
    new_php = """if ($action == 'entry' && $_SERVER["REQUEST_METHOD"] == "POST") {
    $item_name = $_POST['item_name'];
    $short_name = $_POST['short_name'];

    $last_id_stmt = $pdo->prepare("SELECT MAX(id) AS last_id FROM $table_name");
    $last_id_stmt->execute();
    $last_id_row = $last_id_stmt->fetch(PDO::FETCH_ASSOC);
    $new_id = ($last_id_row['last_id'] ?? 0) + 1;

    $sql = "INSERT INTO $table_name (id, item_name, short_name) VALUES (:id, :item_name, :short_name)";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id', $new_id, PDO::PARAM_INT);
    $stmt->bindParam(':item_name', $item_name);
    $stmt->bindParam(':short_name', $short_name);

    if ($stmt->execute()) {
        $_SESSION['message'] = "New record created successfully.";
        $_SESSION['alert_type'] = "success";
    } else {
        $_SESSION['message'] = "Error: " . $stmt->errorInfo()[2];
        $_SESSION['alert_type'] = "danger";
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['short_name']) && isset($_POST['item_name'])) {
    try {
        $sql = "UPDATE $table_name SET short_name = :short_name WHERE item_name = :item_name";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':short_name', $_POST['short_name']);
        $stmt->bindParam(':item_name', $_POST['item_name']);
        if ($stmt->execute()) {
            $_SESSION['message'] = "Record updated successfully.";
            $_SESSION['alert_type'] = "success";
        }
    } catch (Exception $e) {
        $_SESSION['message'] = "Error updating record: " . $e->getMessage();
        $_SESSION['alert_type'] = "danger";
    }
}

try {
    $records_per_page = 20;
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if($page < 1) $page = 1;
    $offset = ($page - 1) * $records_per_page;
    $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

    if ($search) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table_name WHERE item_name LIKE :search OR short_name LIKE :search");
        $stmt->bindValue(':search', "%$search%");
    } else {
        $stmt = $pdo->query("SELECT COUNT(*) FROM $table_name");
    }
    $stmt->execute();
    $total_items = $stmt->fetchColumn();
    $total_pages = ceil($total_items / $records_per_page);

    if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE item_name LIKE :search OR short_name LIKE :search ORDER BY id ASC LIMIT :offset, :limit");
        $stmt->bindValue(':search', "%$search%");
    } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name ORDER BY id ASC LIMIT :offset, :limit");
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $items = [];
    $total_items = 0;
    $total_pages = 0;
}
"""
    content = content[:php_block_start] + new_php + content[php_block_end:]

html_replace1 = "        <?php if($action == 'entry'): ?>\n            <!-- NEW ITEM FORM -->"
html_replace1_to = "            <!-- NEW ITEM FORM -->\n            <?php if($action == 'entry'): ?>"

content = content.replace(html_replace1, html_replace1_to)

html_replace2 = "                </form>\n            </div>\n        <?php else: ?>\n            <!-- TOOLBAR -->"
html_replace2_to = "                </form>\n            </div>\n            <?php endif; ?>\n            <!-- TOOLBAR -->"
content = content.replace(html_replace2, html_replace2_to)

html_replace3 = "                <?php endif; ?>\n            </div>\n        <?php endif; ?>\n    </div>"
html_replace3_to = "                <?php endif; ?>\n            </div>\n    </div>"
content = content.replace(html_replace3, html_replace3_to)

with open(file_path, 'w', encoding='utf-8') as f:
    f.write(content)
print('Done!')
