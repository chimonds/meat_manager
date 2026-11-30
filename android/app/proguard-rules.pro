# Keep kotlinx.serialization generated serializers for the API models.
-keepattributes *Annotation*, InnerClasses, Signature
-keepclassmembers class com.meatmanager.butchery.data.** {
    *** Companion;
    kotlinx.serialization.KSerializer serializer(...);
}
-keep,includedescriptorclasses class com.meatmanager.butchery.data.**$$serializer { *; }
# Retrofit service interfaces and suspend functions.
-keep,allowobfuscation,allowshrinking interface retrofit2.Call
-keep,allowobfuscation,allowshrinking class kotlin.coroutines.Continuation
-keep interface com.meatmanager.butchery.data.ApiService { *; }
