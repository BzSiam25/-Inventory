$files = Get-ChildItem 'C:\Users\User\asset\inventory\*.php'
foreach ($f in $files) {
    $c = Get-Content $f.FullName -Raw
    $newC = $c -replace 'max-height:\s*75vh\s*!important;\r?\n\s*padding-bottom:\s*50px\s*!important;', 'max-height: 60vh !important;'
    if ($c -ne $newC) {
        Set-Content -Path $f.FullName -Value $newC
    }
}
