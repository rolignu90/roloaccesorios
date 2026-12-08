# Agente de caja Rolo (Windows): imprime tickets y abre la gaveta enviando ESC/POS directo a la impresora de tickets.
# Escucha solo en http://localhost:17777 y acepta peticiones de ventas.roloaccesorios.com.
# Impresora: la predeterminada de Windows, o la indicada en la variable de entorno ROLO_TICKET_PRINTER.

$ErrorActionPreference = 'Stop'
$Port = 17777
$AllowedOrigins = @('https://ventas.roloaccesorios.com')

Add-Type -TypeDefinition @"
using System;
using System.ComponentModel;
using System.Runtime.InteropServices;

public static class RoloRawPrinter
{
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    public class DOCINFO
    {
        public string pDocName;
        public string pOutputFile;
        public string pDataType;
    }

    [DllImport("winspool.drv", CharSet = CharSet.Unicode, SetLastError = true)]
    static extern bool OpenPrinter(string name, out IntPtr handle, IntPtr defaults);
    [DllImport("winspool.drv", SetLastError = true)]
    static extern bool ClosePrinter(IntPtr handle);
    [DllImport("winspool.drv", CharSet = CharSet.Unicode, SetLastError = true)]
    static extern int StartDocPrinter(IntPtr handle, int level, [In] DOCINFO info);
    [DllImport("winspool.drv", SetLastError = true)]
    static extern bool EndDocPrinter(IntPtr handle);
    [DllImport("winspool.drv", SetLastError = true)]
    static extern bool StartPagePrinter(IntPtr handle);
    [DllImport("winspool.drv", SetLastError = true)]
    static extern bool EndPagePrinter(IntPtr handle);
    [DllImport("winspool.drv", SetLastError = true)]
    static extern bool WritePrinter(IntPtr handle, byte[] data, int length, out int written);

    public static void Send(string printer, byte[] data)
    {
        IntPtr handle;
        if (!OpenPrinter(printer, out handle, IntPtr.Zero)) throw new Win32Exception(Marshal.GetLastWin32Error());
        try
        {
            DOCINFO info = new DOCINFO { pDocName = "Rolo gaveta", pDataType = "RAW" };
            if (StartDocPrinter(handle, 1, info) == 0) throw new Win32Exception(Marshal.GetLastWin32Error());
            try
            {
                StartPagePrinter(handle);
                int written;
                if (!WritePrinter(handle, data, data.Length, out written)) throw new Win32Exception(Marshal.GetLastWin32Error());
                EndPagePrinter(handle);
            }
            finally { EndDocPrinter(handle); }
        }
        finally { ClosePrinter(handle); }
    }
}
"@

# ESC p m t1 t2 for drawer pin 2 and pin 5; drawers are wired to one of them.
$DrawerKick = [byte[]](0x1B, 0x70, 0x00, 0x19, 0xFA, 0x1B, 0x70, 0x01, 0x19, 0xFA)

function Get-TicketPrinter {
    if ($env:ROLO_TICKET_PRINTER) { return $env:ROLO_TICKET_PRINTER }
    $default = Get-CimInstance Win32_Printer -Filter 'Default=TRUE' | Select-Object -First 1
    if (-not $default) { throw 'No hay impresora predeterminada en Windows.' }
    return $default.Name
}

function Send-Json($response, [int]$status, $payload) {
    $bytes = [System.Text.Encoding]::UTF8.GetBytes(($payload | ConvertTo-Json -Compress))
    $response.StatusCode = $status
    $response.ContentType = 'application/json; charset=utf-8'
    $response.ContentLength64 = $bytes.Length
    $response.OutputStream.Write($bytes, 0, $bytes.Length)
    $response.Close()
}

$listener = New-Object System.Net.HttpListener
$listener.Prefixes.Add("http://localhost:$Port/")
$listener.Start()

while ($listener.IsListening) {
    $context = $listener.GetContext()
    $request = $context.Request
    $response = $context.Response

    try {
        $origin = [string]$request.Headers['Origin']
        $allowed = $origin -and ($AllowedOrigins -contains $origin.TrimEnd('/'))
        if ($allowed) {
            $response.AddHeader('Access-Control-Allow-Origin', $origin)
            $response.AddHeader('Vary', 'Origin')
            $response.AddHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            $response.AddHeader('Access-Control-Allow-Headers', 'Content-Type')
            $response.AddHeader('Access-Control-Allow-Private-Network', 'true')
        }

        $route = "$($request.HttpMethod) $($request.Url.AbsolutePath)"

        if ($request.HttpMethod -eq 'OPTIONS') {
            $response.StatusCode = $(if ($allowed) { 204 } else { 403 })
            $response.Close()
        }
        elseif ($route -eq 'GET /status' -and ($allowed -or -not $origin)) {
            Send-Json $response 200 @{ ok = $true; printer = (Get-TicketPrinter) }
        }
        elseif (-not $allowed) {
            Send-Json $response 403 @{ error = 'origen no permitido' }
        }
        elseif ($route -eq 'POST /drawer') {
            $printer = Get-TicketPrinter
            [RoloRawPrinter]::Send($printer, $DrawerKick)
            Send-Json $response 200 @{ ok = $true; printer = $printer }
        }
        elseif ($route -eq 'POST /ticket') {
            $reader = New-Object System.IO.StreamReader($request.InputStream)
            $data = [Convert]::FromBase64String($reader.ReadToEnd().Trim())
            $reader.Close()
            if ($request.QueryString['drawer'] -eq '1') { $data = [byte[]]($data + $DrawerKick) }
            $printer = Get-TicketPrinter
            [RoloRawPrinter]::Send($printer, $data)
            Send-Json $response 200 @{ ok = $true; printer = $printer }
        }
        else {
            Send-Json $response 404 @{ error = 'no encontrado' }
        }
    }
    catch {
        $message = $_.Exception.Message
        try { Add-Content -Path (Join-Path $PSScriptRoot 'agente.log') -Value "$(Get-Date -Format s) $route $message" } catch {}
        try { Send-Json $response 500 @{ error = $message } } catch {}
    }
}
