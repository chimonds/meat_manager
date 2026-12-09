plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.kotlin.serialization)
}

android {
    namespace = "com.meatmanager.butchery"
    compileSdk = 35

    defaultConfig {
        applicationId = "com.meatmanager.butchery"
        minSdk = 26
        targetSdk = 35
        versionCode = 1
        versionName = "1.0"

        // Server address offered on the sign-in screen. Users can still type another one there
        // (for a development server, http://10.0.2.2:8000 is the computer running the emulator).
        buildConfigField("String", "DEFAULT_SERVER_URL", "\"https://butchery.nyamaerp.com\"")
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions {
        jvmTarget = "17"
    }
    buildFeatures {
        compose = true
        buildConfig = true
    }
}

// Translations live in the Laravel project's lang/ folder (shared with the web page and the
// server); copy them into the app's assets so there is one set of translations.
val copyTranslations by tasks.registering(Copy::class) {
    from(rootProject.file("../lang")) { include("*.json") }
    into(layout.buildDirectory.dir("generated/i18n-assets/i18n"))
}
android.sourceSets["main"].assets.srcDir(layout.buildDirectory.dir("generated/i18n-assets"))
tasks.named("preBuild") { dependsOn(copyTranslations) }

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.lifecycle.runtime.compose)
    implementation(libs.androidx.lifecycle.viewmodel.compose)
    implementation(libs.androidx.activity.compose)
    implementation(platform(libs.androidx.compose.bom))
    implementation(libs.androidx.compose.ui)
    implementation(libs.androidx.compose.ui.tooling.preview)
    implementation(libs.androidx.compose.material3)
    implementation(libs.androidx.compose.material.icons)
    implementation(libs.androidx.navigation.compose)
    implementation(libs.androidx.datastore.preferences)
    implementation(libs.retrofit)
    implementation(libs.retrofit.kotlinx.serialization)
    implementation(libs.okhttp)
    implementation(libs.kotlinx.serialization.json)
    debugImplementation(libs.androidx.compose.ui.tooling)
}
