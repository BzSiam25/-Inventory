<?php
$file_path = 'C:/Users/User/asset/inventory/resign.php';
$content = file_get_contents($file_path);

$replacements = [
    'padding: 2rem 1.5rem;' => 'padding: 1rem 1rem;',
    'margin-bottom: 1.5rem;' => 'margin-bottom: 1rem;',
    'font-size: 1.75rem;' => 'font-size: 1.5rem;',
    'gap: 1.25rem;' => 'gap: 1rem;',
    'margin-bottom: 2rem;' => 'margin-bottom: 1rem;',
    'padding: 1.5rem;' => 'padding: 1rem;',
    'width: 48px;' => 'width: 40px;',
    'height: 48px;' => 'height: 40px;',
    'font-size: 1.25rem;' => 'font-size: 1.1rem;',
    'font-size: 1.5rem;' => 'font-size: 1.25rem;',
    'margin-bottom: 1.5rem;' => 'margin-bottom: 1rem;',
    'top: 15px;' => 'top: 12px;',
    'width: 32px;' => 'width: 26px;',
    'height: 32px;' => 'height: 26px;',
    'margin: 0 auto 10px;' => 'margin: 0 auto 5px;',
    'padding-bottom: 1.5rem;' => 'padding-bottom: 1rem;',
    'width: 64px;' => 'width: 48px;',
    'height: 64px;' => 'height: 48px;',
    'padding: 12px 20px;' => 'padding: 8px 16px;',
    'padding: 12px 24px;' => 'padding: 8px 20px;',
    'padding: 12px 16px;' => 'padding: 8px 12px;',
    '.table-responsive { border-radius: 8px; border: 1px solid #e2e8f0; }' => '.table-responsive { border-radius: 8px; border: 1px solid #e2e8f0; max-height: 250px; overflow-y: auto; }',
    'background: #f8fafc;' => 'background: #f8fafc; position: sticky; top: 0; z-index: 10;'
];

foreach ($replacements as $search => $replace) {
    $content = str_replace($search, $replace, $content);
}

// Additional fix for the search inputs and button
$content = str_replace('<h5 class="mb-4 fw-bold" style="color: #0f172a;">Clearance Progress</h5>', '<h6 class="mb-3 fw-bold" style="color: #0f172a;">Clearance Progress</h6>', $content);
$content = str_replace('<h5 class="mb-3 fw-bold" style="color: #0f172a;">Search Employee</h5>', '<h6 class="mb-2 fw-bold" style="color: #0f172a;">Search Employee</h6>', $content);
$content = str_replace('<div class="col-md-9 col-lg-10 p-4"', '<div class="col-md-9 col-lg-10 p-2"', $content);

file_put_contents($file_path, $content);
echo "Size reduced!";
?>
