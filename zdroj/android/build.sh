#!/bin/sh
# Sestaví ../public/stahnout/sup-fotofinis.apk bez Gradle (Ubuntu: apt install android-sdk-platform-23 aapt apksigner zipalign dalvik-exchange).
# Podpisový klíč sup-fotofinis.jks musí zůstat stejný – jinak novou verzi nejde nainstalovat přes starou.
set -e
cd "$(dirname "$0")"
SDK=/usr/lib/android-sdk
JAR=$SDK/platforms/android-23/android.jar
rm -rf build && mkdir -p build/gen build/obj build/dex ../public/stahnout
aapt package -f -m -J build/gen -M AndroidManifest.xml -S res -I "$JAR"
javac -nowarn -Xlint:-options -source 8 -target 8 -encoding UTF-8 -bootclasspath "$JAR" -d build/obj $(find src build/gen -name '*.java')
dalvik-exchange --dex --min-sdk-version=23 --output=build/dex/classes.dex build/obj
aapt package -f -M AndroidManifest.xml -S res -A assets -I "$JAR" -F build/unsigned.apk build/dex
zipalign -f 4 build/unsigned.apk build/aligned.apk
# klíč je v projektu jako sup-fotofinis.jks.b64 (text) – obnovit z něj
if [ ! -f sup-fotofinis.jks ] && [ -f sup-fotofinis.jks.b64 ]; then base64 -d sup-fotofinis.jks.b64 > sup-fotofinis.jks; fi
if [ ! -f sup-fotofinis.jks ]; then
  keytool -genkeypair -noprompt -keystore sup-fotofinis.jks -storetype PKCS12 -alias supff -keyalg RSA -keysize 2048 -validity 10000 \
    -storepass supfotofinis -keypass supfotofinis -dname "CN=SUP zavody, O=SUP zavody, C=CZ"
fi
apksigner sign --v4-signing-enabled false --ks sup-fotofinis.jks --ks-pass pass:supfotofinis --key-pass pass:supfotofinis --out ../public/stahnout/sup-fotofinis.apk build/aligned.apk
apksigner verify --print-certs ../public/stahnout/sup-fotofinis.apk | head -1
ls -l ../public/stahnout/sup-fotofinis.apk
