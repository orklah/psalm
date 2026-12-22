# Describes each Psalm process that is older than 45 s, twice, and its trace
param([string]$Trace)
$seen = @{}
while ($true) {
    Start-Sleep -Seconds 10
    $all = Get-CimInstance Win32_Process
    $old = $all | Where-Object { $_.Name -eq 'php.exe' -and $_.CommandLine -match 'EndToEnd/../../psalm' -and ((Get-Date) - $_.CreationDate).TotalSeconds -gt 45 }
    foreach ($p in $old) {
        if ($seen[$p.ProcessId] -ge 2) { continue }
        $seen[$p.ProcessId] = 1 + $seen[$p.ProcessId]
        $t = Get-Process -Id $p.ProcessId -ErrorAction SilentlyContinue
        $threads = ($t.Threads | ForEach-Object { "$($_.ThreadState)/$($_.WaitReason)" }) -join ','
        "=== OLD {0} parent {1} started {2:HH:mm:ss.fff} now {3:HH:mm:ss} cpu {4} handles {5} threads {6}" -f $p.ProcessId, $p.ParentProcessId, $p.CreationDate, (Get-Date), $t.CPU, $t.HandleCount, $threads
        "    " + $p.CommandLine
        $parent = $all | Where-Object { $_.ProcessId -eq $p.ParentProcessId }
        "    parent: " + $parent.Name + " " + $parent.CommandLine
        "    children: " + (($all | Where-Object { $_.ParentProcessId -eq $p.ProcessId } | ForEach-Object { "$($_.ProcessId) $($_.Name)" }) -join ', ')
        Get-ChildItem "$Trace*" | Select-String -Pattern "pid $($p.ProcessId) " | ForEach-Object { "    trace " + $_.Line }
    }
}
