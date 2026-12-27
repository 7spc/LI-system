package iq.li.care;
import android.app.*;
import android.content.Intent;
import com.google.firebase.messaging.*;
public final class PushService extends FirebaseMessagingService {
    @Override public void onMessageReceived(RemoteMessage message){
        if(!"refresh".equals(message.getData().get("event")))return;
        NotificationManager nm=getSystemService(NotificationManager.class);
        if(!nm.areNotificationsEnabled())return;
        PendingIntent open=PendingIntent.getActivity(this,0,new Intent(this,MainActivity.class)
            .setAction("iq.li.care.UPDATES"),PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
        nm.notify(26,new Notification.Builder(this,"care-events").setContentTitle("LI Care")
            .setContentText(getSharedPreferences("appearance",MODE_PRIVATE).getBoolean("english",false)?"New update in the app":"تحديث جديد داخل التطبيق").setSmallIcon(R.drawable.pulse)
            .setVisibility(Notification.VISIBILITY_PRIVATE).setOnlyAlertOnce(true)
            .setContentIntent(open).setAutoCancel(true).build());
    }
}
