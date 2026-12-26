package iq.li.care;
import com.google.firebase.messaging.FirebaseMessaging;
final class Cloud {
    static void token(java.util.function.Consumer<String> callback){
        FirebaseMessaging.getInstance().getToken().addOnSuccessListener(callback::accept);
    }
}
