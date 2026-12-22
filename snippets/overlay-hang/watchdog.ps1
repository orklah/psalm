# Dumps the process tree and the native stacks when a Psalm process is about to time out, or a round takes too long
param([string]$Round, [string]$Trace)
$cdb = @(Get-ChildItem 'C:\Program Files (x86)\Windows Kits\10\Debuggers\x64\cdb.exe' -ErrorAction SilentlyContinue)[0]
"cdb: $($cdb.FullName)"
$env:_NT_SYMBOL_PATH = 'srv*C:\symbols*https://msdl.microsoft.com/download/symbols;C:\tools\php-debug'
$dumped = @{}
function Dump($why, $all) {
    "=== $why at $(Get-Date -Format HH:mm:ss.fff)"
    foreach ($p in $all) {
        $t = Get-Process -Id $p.ProcessId -ErrorAction SilentlyContinue
        $threads = ($t.Threads | ForEach-Object { "$($_.ThreadState)/$($_.WaitReason)" }) -join ','
        $c = [string]$p.CommandLine; if ($c.Length -gt 330) { $c = $c.Substring(0, 120) + ' ... ' + $c.Substring($c.Length - 200) }
        "{0} < {1} {2} started {3:HH:mm:ss.fff} cpu {4} handles {5} {6} :: {7}" -f $p.ProcessId, $p.ParentProcessId, $p.Name, $p.CreationDate, $t.CPU, $t.HandleCount, $threads, $c
    }
    if ($cdb) { foreach ($p in $all | Where-Object { $_.Name -eq 'php.exe' }) {
        "--- stack of $($p.ProcessId)"
        & $cdb.FullName -pv -p $p.ProcessId -c '~*kn 40; qd' 2>&1 | Select-String -Pattern '^[0-9a-f]{2} |^\.? *[0-9]+  Id:' | ForEach-Object { $_.Line }
    } }
    "--- end of the trace"; Get-Content $Trace -Tail 14 -ErrorAction SilentlyContinue
    "--- temporary output files"; Get-ChildItem "$env:TEMP\sf_proc_*" -ErrorAction SilentlyContinue | ForEach-Object { "$($_.Name) $($_.Length) $($_.LastWriteTime.ToString('HH:mm:ss.fff'))" }
}
while ($true) {
    Start-Sleep -Seconds 5
    $all = @(Get-CimInstance Win32_Process | Where-Object { $_.Name -in 'php.exe', 'cmd.exe' })
    $old = @($all | Where-Object { $_.Name -eq 'php.exe' -and $_.CommandLine -match '/../../psalm|composer' -and ((Get-Date) - $_.CreationDate).TotalSeconds -gt 70 -and -not $dumped[$_.ProcessId] })
    if ($old) { foreach ($p in $old) { $dumped[$p.ProcessId] = $true }; Dump "OLD PROCESS $($old.ProcessId -join ' ')" $all }
    $r = Get-Item $Round -ErrorAction SilentlyContinue
    if ($r -and -not $dumped[[string]$r.LastWriteTime.Ticks] -and ((Get-Date) - $r.LastWriteTime).TotalSeconds -gt 360) {
        $dumped[[string]$r.LastWriteTime.Ticks] = $true
        Dump 'LONG ROUND' $all; Start-Sleep -Seconds 5
        Dump 'LONG ROUND, 5 s later' @(Get-CimInstance Win32_Process | Where-Object { $_.Name -in 'php.exe', 'cmd.exe' })
    }
}
