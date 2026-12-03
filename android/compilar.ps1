# Arma android\build\tesoros.apk (sin Android Studio ni Gradle).
#   powershell -ExecutionPolicy Bypass -File android\compilar.ps1
# Necesita C:\android-tools con jdk\ y sdk\ (platforms;android-35 y build-tools;35.0.0).
# La firma queda en C:\android-tools\firma: GUARDALA. Sin ella no se puede actualizar la app ya instalada.
$ErrorActionPreference = 'Stop'
$tools = 'C:\android-tools'
$env:JAVA_HOME = "$tools\jdk"
$env:PATH = "$tools\jdk\bin;$env:PATH"
$bt = "$tools\sdk\build-tools\35.0.0"
$jar = "$tools\sdk\platforms\android-35\android.jar"
$here = $PSScriptRoot
$out = "$here\build"

function Invoke-Tool { param($exe) & $exe @args; if ($LASTEXITCODE -ne 0) { throw "Falló: $exe" } }

if (Test-Path $out) { Remove-Item -Recurse -Force $out }
New-Item -ItemType Directory -Force "$out\res\drawable-nodpi", "$out\classes", "$out\dex" | Out-Null
Copy-Item "$here\..\icon-192.png" "$out\res\drawable-nodpi\icon.png"

Invoke-Tool "$bt\aapt2.exe" compile --dir "$out\res" -o "$out\res.zip"
Invoke-Tool "$bt\aapt2.exe" link -o "$out\base.apk" -I $jar --manifest "$here\AndroidManifest.xml" `
    --min-sdk-version 29 --target-sdk-version 34 --version-code 1 --version-name 1.0 "$out\res.zip"
$fuentes = (Get-ChildItem "$here\src" -Recurse -Filter *.java).FullName
Invoke-Tool "$tools\jdk\bin\javac.exe" --release 11 -encoding UTF-8 -cp $jar -d "$out\classes" $fuentes
$clases = (Get-ChildItem "$out\classes" -Recurse -Filter *.class).FullName
Invoke-Tool "$bt\d8.bat" --release --min-api 29 --lib $jar --output "$out\dex" $clases
Push-Location "$out\dex"
try { Invoke-Tool "$bt\aapt.exe" add "$out\base.apk" classes.dex | Out-Null } finally { Pop-Location }
Invoke-Tool "$bt\zipalign.exe" -f -p 4 "$out\base.apk" "$out\alineado.apk"

$firma = "$tools\firma"
$llave = "$firma\tesoros.keystore"
$clave = "$firma\clave.txt"
if (-not (Test-Path $llave)) {
    New-Item -ItemType Directory -Force $firma | Out-Null
    [Guid]::NewGuid().ToString('N') | Out-File $clave -Encoding ascii -NoNewline
    Invoke-Tool "$tools\jdk\bin\keytool.exe" -genkeypair -keystore $llave -alias tesoros -keyalg RSA -keysize 2048 `
        -validity 10000 -dname 'CN=Tesoros' "-storepass:file" $clave "-keypass:file" $clave
}
Invoke-Tool "$bt\apksigner.bat" sign --ks $llave --ks-key-alias tesoros --ks-pass "file:$clave" --out "$out\tesoros.apk" "$out\alineado.apk"
Invoke-Tool "$bt\apksigner.bat" verify "$out\tesoros.apk"
Remove-Item "$out\base.apk", "$out\alineado.apk"
"Listo: $out\tesoros.apk"
