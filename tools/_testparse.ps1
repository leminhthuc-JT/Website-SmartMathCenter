function CsvRows($text) {
    $clean = ([string]$text).TrimStart([char]0xFEFF)
    if ($clean.Trim() -eq '') { return ,@() }
    $rows = @($clean.TrimEnd() -split "`r?`n" | ConvertFrom-Csv)
    return ,$rows
}
$t = [string][char]0xFEFF + "a,b`r`n1,2`r`n"
$r = CsvRows $t
Write-Host ('type=' + $r.GetType().FullName + ' count=' + $r.Count + ' first=' + $r[0].a)
$e = CsvRows ([string][char]0xFEFF + 'a,b')
Write-Host ('emptyNull=' + ($null -eq $e) + ' count=' + $e.Count)
$one = CsvRows ([string][char]0xFEFF + "a,b`r`n1,2")
Write-Host ('oneType=' + $one.GetType().FullName + ' count=' + $one.Count + ' first=' + $one[0].a)
