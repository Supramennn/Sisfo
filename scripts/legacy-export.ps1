<#
.SYNOPSIS
Ekspor tabel database legacy Sisfokom (SQL Server) ke CSV untuk staging Laravel.

.DESCRIPTION
PHP proyek ini tidak memakai driver sqlsrv, jadi ekspor memakai .NET SqlClient bawaan Windows.
Kredensial dibaca dari environment variable LEGACY_DB_* (jangan ditulis di repo):
  LEGACY_DB_HOST, LEGACY_DB_PORT, LEGACY_DB_DATABASE, LEGACY_DB_USERNAME, LEGACY_DB_PASSWORD

Contoh:
  $env:LEGACY_DB_HOST = '192.168.18.12'
  $env:LEGACY_DB_DATABASE = 'sisfo_bams'
  $env:LEGACY_DB_USERNAME = 'migration_reader'
  $env:LEGACY_DB_PASSWORD = '...'
  powershell -ExecutionPolicy Bypass -File scripts/legacy-export.ps1

Hasil CSV ditulis ke storage/app/legacy-export (diabaikan git). NULL ditulis sebagai \N.
#>
param(
    [string]$Server = $env:LEGACY_DB_HOST,
    [string]$Port = $env:LEGACY_DB_PORT,
    [string]$Database = $env:LEGACY_DB_DATABASE,
    [string]$Username = $env:LEGACY_DB_USERNAME,
    [string]$Password = $env:LEGACY_DB_PASSWORD,
    [string]$OutDir,
    [string[]]$Tables = @()
)

$ErrorActionPreference = 'Stop'

if (-not $Server) { throw 'LEGACY_DB_HOST / -Server wajib diisi.' }
if (-not $Database) { $Database = 'sisfo_bams' }
if (-not $Port) { $Port = '1433' }
if (-not $OutDir) { $OutDir = Join-Path $PSScriptRoot '..\storage\app\legacy-export' }

if ($Tables.Count -gt 0) {
    $Tables = @($Tables | ForEach-Object { $_ -split ',' } | ForEach-Object { $_.Trim() } | Where-Object { $_ })
}

if ($Tables.Count -eq 0) {
    $Tables = @(
        'ms_barang', 'ms_satuan', 'ms_supplier', 'ms_customer', 'ms_gudang',
        'ms_kas_bank', 'ms_coa', 'ms_biaya', 'ms_hutang', 'ms_piutang', 'ms_setting',
        'tbl_master_gl', 'temp_master_gl',
        'trx_pembelian_h', 'trx_pembelian_det', 'trx_penjualan_h', 'trx_penjualan_det',
        'trx_opname_h', 'trx_opname_det', 'trx_jv_h', 'trx_jv_det', 'trx_biaya',
        'trx_deposit', 'trx_pelunasan_hutang_h', 'trx_pelunasan_hutang_det',
        'trx_pelunasan_piutang_h', 'trx_pelunasan_piutang_det'
    )
}

if (-not ('LegacyCsvExporter' -as [type])) {
    $source = @'
using System;
using System.Data.SqlClient;
using System.Globalization;
using System.IO;
using System.Text;

public static class LegacyCsvExporter
{
    public static long Export(SqlConnection connection, string table, string path, int timeout)
    {
        var inv = CultureInfo.InvariantCulture;

        using (var command = connection.CreateCommand())
        {
            command.CommandText = "SELECT * FROM [" + table + "]";
            command.CommandTimeout = timeout;

            using (var reader = command.ExecuteReader())
            using (var writer = new StreamWriter(path, false, new UTF8Encoding(false)))
            {
                int fieldCount = reader.FieldCount;

                for (int i = 0; i < fieldCount; i++)
                {
                    if (i > 0) writer.Write(',');
                    writer.Write(Escape(reader.GetName(i)));
                }
                writer.WriteLine();

                long count = 0;
                var fields = new string[fieldCount];

                while (reader.Read())
                {
                    for (int i = 0; i < fieldCount; i++)
                    {
                        fields[i] = Escape(Format(reader.GetValue(i), inv));
                    }

                    writer.WriteLine(string.Join(",", fields));
                    count++;
                }

                return count;
            }
        }
    }

    private static string Format(object value, CultureInfo inv)
    {
        if (value == null || value is DBNull) return "\\N";
        if (value is bool) return ((bool)value) ? "1" : "0";
        if (value is DateTime) return ((DateTime)value).ToString("yyyy-MM-dd HH:mm:ss", inv);
        if (value is double || value is float || value is decimal)
        {
            return Convert.ToDecimal(value, inv).ToString("0.############", inv);
        }
        if (value is byte[]) return Convert.ToBase64String((byte[])value);
        return Convert.ToString(value, inv);
    }

    private static string Escape(string text)
    {
        if (text == null) text = "";
        if (text.IndexOfAny(new[] { ',', '"', '\r', '\n' }) >= 0)
        {
            return "\"" + text.Replace("\"", "\"\"") + "\"";
        }
        return text;
    }
}
'@

    Add-Type -TypeDefinition $source -ReferencedAssemblies 'System.Data' | Out-Null
}

$builder = New-Object System.Data.SqlClient.SqlConnectionStringBuilder
if ($Port) { $builder['Data Source'] = "$Server,$Port" } else { $builder['Data Source'] = $Server }
$builder['Initial Catalog'] = $Database
if ($Username) {
    $builder['User ID'] = $Username
    $builder['Password'] = $Password
    $builder['Integrated Security'] = $false
} else {
    $builder['Integrated Security'] = $true
}
$builder['Connect Timeout'] = 15
$builder['TrustServerCertificate'] = $true
$builder['Encrypt'] = $false

$connection = New-Object System.Data.SqlClient.SqlConnection $builder.ConnectionString
$connection.Open()

try {
    New-Item -ItemType Directory -Force -Path $OutDir | Out-Null

    foreach ($table in $Tables) {
        if ($table -notmatch '^[A-Za-z0-9_]+$') { throw "Nama tabel tidak valid: $table" }

        $filePath = Join-Path $OutDir "$table.csv"
        $jumlah = [LegacyCsvExporter]::Export($connection, $table, $filePath, 600)
        Write-Output "$table=$jumlah"
    }
} finally {
    $connection.Close()
}
