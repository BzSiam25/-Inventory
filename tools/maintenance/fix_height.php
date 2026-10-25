<?php
$file_path = 'C:/Users/User/asset/inventory/manage_employees.php';
$content = file_get_contents($file_path);

// CSS changes
$content = str_replace(
    ".company-header-container { text-align: center; margin-bottom: 40px; margin-top: 10px; }",
    ".company-header-container { text-align: center; margin-bottom: 20px; margin-top: 0px; }",
    $content
);

$content = str_replace(
    "padding: 30px;\n            margin-bottom: 30px;",
    "padding: 20px;\n            margin-bottom: 15px;",
    $content
);

$content = str_replace(
    "margin-bottom: 25px;\n            border-bottom: 1px solid #f1f5f9;\n            padding-bottom: 15px;",
    "margin-bottom: 15px;\n            border-bottom: 1px solid #f1f5f9;\n            padding-bottom: 10px;",
    $content
);

$content = str_replace(
    ".view-table-container {\n            background: #ffffff !important;\n            border: 1px solid #e1e4e8 !important;\n            border-radius: 12px !important;\n            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05) !important;\n            padding: 30px;\n            margin-top: 30px;\n        }",
    ".view-table-container {\n            background: #ffffff !important;\n            border: 1px solid #e1e4e8 !important;\n            border-radius: 12px !important;\n            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05) !important;\n            padding: 15px;\n            margin-top: 15px;\n        }\n        .table-responsive {\n            max-height: 40vh;\n            overflow-y: auto;\n        }\n        .table thead th { position: sticky; top: 0; z-index: 100; }",
    $content
);

$content = str_replace(
    "padding: 15px !important;",
    "padding: 10px !important;",
    $content
);

// HTML Changes
$content = str_replace(
    "<div class=\"col-12 mt-4\">",
    "<div class=\"col-12 mt-3\">",
    $content
);

$content = str_replace(
    "margin-bottom: 24px;",
    "margin-bottom: 12px;",
    $content
);

$content = str_replace(
    "<div class=\"col-md-9 col-lg-10 p-4\"",
    "<div class=\"col-md-9 col-lg-10 p-3\"",
    $content
);

$content = str_replace(
    "<h4 class=\"mb-3\">",
    "<h4 class=\"mb-2\">",
    $content
);

file_put_contents($file_path, $content);
echo "Height reduced!";
?>
