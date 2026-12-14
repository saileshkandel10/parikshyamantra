# ParikshyaMantra Mobile App (Android)

Flutter student app for ParikshyaMantra (Learn. Practice. Achieve.).
Package `com.parikshyamantra.app`, version **1.0.0+1**, minSdk 24,
targetSdk/compileSdk 36, **arm64-v8a only** in the current build.

The app talks to the Student API v1 (`docs/API.md`) at
`https://parikshyamantra.vercel.app/api/v1` with Sanctum bearer tokens.
Paid courses/tests/materials link out to the web checkout — no in-app
payment in v1. Demo student: `student@demo.parikshyamantra.local`
(the login screen hint fills the demo credentials).

> Backend note: the production backend currently runs on temporary
> self-seeding SQLite on Vercel (resets on cold start) with demo mode
> enabled. Do not promote the app to real users, or take real payments,
> until a permanent database/storage, real payment gateway credentials,
> and demo mode being switched off are in place.

## Download (current)

- APK: `parikshyamantra-app-release.apk`, 18,963,844 bytes (~19 MB),
  SHA-256 `76bf8536cbf8ab16753f4dde9f3d6da17585ca5ea131c8758c94c980c834f693`
- Hosted at
  https://muse.ai/files/1508879552302983/3161593737526096/ub7fl6kuspoi28d7bim3gw87/parikshyamantra-app-release.apk
- **This link expires 2026-12-16T16:37:22Z.** It is Muse file hosting
  (anyone with the link can download); the GitHub connector available to
  the build environment has no release-asset upload tool, so a GitHub
  Release could not be used. Before the expiry, re-host the APK
  somewhere permanent (GitHub Release asset, Vercel Blob, or the
  production domain) and update the env vars below — no code change or
  rebuild of the app is needed, only a redeploy after changing env.

## How the website shows the download

`config/app.php` reads three env vars, shared to every Inertia page by
`HandleInertiaRequests` as `androidApkUrl` / `androidApkVersion` /
`androidApkSize`. When `ANDROID_APK_URL` is set, the download button
appears on the login page, the homepage mobile-app section, and the
public footer; when unset, the homepage shows the app waitlist instead.

Production (Vercel project `parikshyamantra`) values set 2026-12-14:

| Env var | Value |
|---|---|
| `ANDROID_APK_URL` | the hosted APK URL above |
| `ANDROID_APK_VERSION` | `1.0.0` |
| `ANDROID_APK_SIZE` | `19 MB` |

Changing env vars requires a production redeploy to take effect.

## Signing

The current APK is **debug-signed** (`CN=Android Debug`, cert SHA-256
`66afd072e997850c236b3a90e75d6566f9fe412906e4cbf7076f1cd8abb2e26b`).
It installs by sideloading (users must allow "install unknown apps"),
and Android will refuse to upgrade it in place with a differently-signed
build. Before any Play Store submission or public promotion:

1. Generate a release keystore and keep it (plus passwords) backed up
   outside the repo — losing it means losing the ability to update the
   app under the same package name.
2. Add a `key.properties`-driven `signingConfigs.release` in
   `android/app/build.gradle.kts` and point the release build type at it.
3. Bump `version` in `pubspec.yaml` for every release.
4. Build an app bundle (`flutter build appbundle --release`) for Play,
   or a universal/multi-ABI APK (`--split-per-abi`) for direct download
   so 32-bit devices are covered too.

## Rebuilding

Flutter source lives outside this repo (locally
`~/workspace/projects/parikshyamantra-mobile`, source zip
`parikshyamantra-mobile-source.zip` alongside it). Toolchain used for
the 1.0.0 build: Flutter 3.50.3 / Dart 3.14.3, Temurin JDK 17,
Android SDK platform 36 + build-tools 36.0.0, NDK 28.2.13676358
(r28c, required by the Flutter Gradle plugin even though the app has
no native code of its own).

```bash
export JAVA_HOME=$HOME/workspace/tools/jdk17
export ANDROID_HOME=$HOME/workspace/tools/android-sdk
export PATH=$HOME/workspace/tools/flutter/bin:$JAVA_HOME/bin:$PATH
flutter pub get
flutter analyze   # info-level deprecation notices only at 1.0.0
flutter test      # 7 tests, all passing at 1.0.0
flutter build apk --release --target-platform android-arm64
# output: build/app/outputs/flutter-apk/app-release.apk
```

Build-environment gotchas encountered on 2026-12-14 (sandboxed VM):

- Java loopback sockets hang without `-Djava.net.preferIPv4Stack=true`
  (Gradle daemon then fails with "Could not dispatch a message to the
  daemon"). Pass it via `JAVA_TOOL_OPTIONS`.
- Java does not use the `https_proxy` env vars: Gradle/sdkmanager
  downloads need `-Dhttps.proxyHost/-Dhttps.proxyPort` (plus proxy
  credentials) and a truststore containing the egress proxy CA
  (`javax.net.ssl.trustStore`), otherwise PKIX path building fails.
- `/tmp` is a small tmpfs; point `TMPDIR` at disk-backed storage for
  large extractions (e.g. the NDK).
- A stale Gradle daemon from an interrupted build holds the journal
  cache lock; kill leftover `GradleDaemon` processes before retrying.

## Release checklist

1. Bump version, build, verify with `aapt2 dump badging` and
   `apksigner verify --print-certs`; record size + SHA-256 here.
2. Host the APK permanently; confirm the URL downloads with HTTP 200.
3. Update `ANDROID_APK_URL` / `ANDROID_APK_VERSION` / `ANDROID_APK_SIZE`
   in Vercel production env and redeploy.
4. Verify `/login` and `/` page props contain the new `androidApkUrl`
   and the download buttons render.
5. Install on a real arm64 phone: login with the demo student, open
   Home/Courses/Tests/Materials, run a practice test end to end.
