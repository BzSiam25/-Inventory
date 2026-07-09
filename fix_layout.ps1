$files = Get-ChildItem 'C:\Users\User\asset\inventory\*.php'
foreach ($f in $files) {
    $c = Get-Content $f.FullName -Raw
    $changed = $false
    
    # 1. Fix body overflow and height
    if ($c -match 'overflow-y:\s*hidden\s*!important;\s*height:\s*100vh\s*!important;') {
        $c = $c -replace 'overflow-y:\s*hidden\s*!important;\s*height:\s*100vh\s*!important;', "overflow-y: auto !important;`n        height: auto !important;"
        $changed = $true
    }
    
    # 2. Remove max-height from table-container to let it expand naturally
    if ($c -match 'max-height:\s*60vh\s*!important;') {
        $c = $c -replace 'max-height:\s*60vh\s*!important;', "max-height: none !important;"
        $changed = $true
    }
    if ($c -match 'max-height:\s*75vh\s*!important;') {
        $c = $c -replace 'max-height:\s*75vh\s*!important;', "max-height: none !important;"
        $changed = $true
    }
    
    if ($changed) {
        Set-Content -Path $f.FullName -Value $c
    }
}
