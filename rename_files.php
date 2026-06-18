<?php
function renameRecursive($dir) {
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        $newName = str_replace(' (1)', '', $item);
        $newPath = $dir . DIRECTORY_SEPARATOR . $newName;
        
        if ($path !== $newPath) {
            echo "Renaming $path to $newPath\n";
            if (is_dir($path)) {
                // If it's a directory, rename it then recurse
                if (rename($path, $newPath)) {
                    renameRecursive($newPath);
                } else {
                    echo "Failed to rename directory $path\n";
                }
            } else {
                if (rename($path, $newPath)) {
                    // Success
                } else {
                    echo "Failed to rename file $path\n";
                }
            }
        } else if (is_dir($path)) {
            renameRecursive($path);
        }
    }
}

$root = 'C:\Users\user\inventory (1)';
renameRecursive($root);
echo "Renaming complete.\n";
