# Teacher Portal APK

1. App ka link pehle se dala hua hai: https://gsvm.auxorasystems.com (badalna ho toh `gradle.properties` mein `appUrl`).
2. APK banao, dono mein se ek tareeka:
   - **Android Studio:** ye folder kholo > Build > Generate App Bundles or APKs > Build APK(s). (Command: `./gradlew assembleRelease`)
   - **GitHub:** is folder ki files ek **private** repo mein daalo > Actions > APK > Artifacts se download.
3. APK: `app/build/outputs/apk/release/app-release.apk`

`app/school.jks` aur `keyPassword` sambhal kar rakho, kisi ko mat do. Inke bina purane app par update install nahi hoga.
