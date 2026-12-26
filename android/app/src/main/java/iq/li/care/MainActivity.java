package iq.li.care;

import android.Manifest;
import android.animation.ValueAnimator;
import android.app.*;
import android.content.*;
import android.content.pm.PackageManager;
import android.graphics.*;
import android.graphics.drawable.GradientDrawable;
import android.location.*;
import android.os.*;
import android.text.*;
import android.view.*;
import android.view.animation.DecelerateInterpolator;
import android.widget.*;
import org.json.*;
import java.util.*;
import java.util.concurrent.*;
import java.util.concurrent.atomic.AtomicLong;

public final class MainActivity extends Activity {
    final Link link=new Link();
    final ExecutorService io=Executors.newSingleThreadExecutor(), events=Executors.newSingleThreadExecutor();
    final AtomicLong epoch=new AtomicLong();
    final Handler ui=new Handler(Looper.getMainLooper());
    static final int INK=0xff12384b,GREEN=0xff007267,MINT=0xffdaf8ee,PALE=0xffeff6f8,GRAY=0xff456476,WHITE=Color.WHITE;
    static final String CHANNEL="care-events";
    JSONObject data=new JSONObject();
    LinearLayout root,body,nav;
    ScrollView scroll;
    TextView notice;
    Location here;
    LocationListener locator;
    boolean busy=false,watching=false;
    int page=0;
    int dp(int n){return Math.round(getResources().getDisplayMetrics().density*n);}
    String str(JSONObject j,String k){return j==null||j.isNull(k)?"":j.optString(k);}
    JSONObject at(JSONArray list,int i){return list.optJSONObject(i);}
    String money(long v){return String.format(Locale.US,"%,d د.ع",v);}
    void toast(String s){Toast.makeText(this,s,Toast.LENGTH_LONG).show();}
    GradientDrawable paint(int color,int r){
        GradientDrawable d=new GradientDrawable();d.setColor(color);d.setCornerRadius(dp(r));return d;
    }
    <T extends View>T put(LinearLayout parent,T view){
        LinearLayout.LayoutParams lp=new LinearLayout.LayoutParams(-1,-2);lp.setMargins(0,dp(4),0,dp(4));
        parent.addView(view,lp);return view;
    }
    LinearLayout box(LinearLayout p,int color){
        LinearLayout v=new LinearLayout(this);v.setOrientation(LinearLayout.VERTICAL);
        v.setPadding(dp(16),dp(12),dp(16),dp(12));v.setBackground(paint(color,19));return put(p,v);
    }
    TextView text(LinearLayout p,String s,int size,int color){
        TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(color);
        t.setTextDirection(View.TEXT_DIRECTION_FIRST_STRONG_RTL);t.setGravity(Gravity.START);
        if(size>=18)t.setTypeface(Typeface.DEFAULT_BOLD);return put(p,t);
    }
    Button button(LinearLayout p,String s,Runnable action){
        Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setTextColor(WHITE);b.setTextSize(15);
        b.setBackground(paint(GREEN,14));b.setOnClickListener(v->{if(!busy)action.run();});return put(p,b);
    }
    EditText field(LinearLayout p,String label,int type,int limit){
        EditText e=new EditText(this);e.setSingleLine(true);e.setHint(label);e.setInputType(type);
        e.setSaveEnabled(false);e.setTextSize(16);e.setTextColor(INK);e.setHintTextColor(GRAY);
        e.setPadding(dp(13),dp(14),dp(13),dp(14));e.setBackground(paint(PALE,12));
        e.setFilters(new InputFilter[]{new InputFilter.LengthFilter(limit)});return put(p,e);
    }
    CheckBox check(LinearLayout p,String s){
        CheckBox b=new CheckBox(this);b.setText(s);b.setTextColor(INK);b.setMinHeight(dp(46));return put(p,b);
    }
    String val(EditText e){return e.getText().toString().trim();}
    void hero(String title,String note){
        LinearLayout h=box(body,GREEN);
        GradientDrawable bg=new GradientDrawable(GradientDrawable.Orientation.TL_BR,new int[]{0xff0c324b,0xff006e62});
        bg.setCornerRadius(dp(24));h.setBackground(bg);
        text(h,"LI  +   /   CARE                       العراق",13,0xff9df2d9);
        text(h,title,24,WHITE);text(h,note,14,0xffc3e9e8);
        View pulse=new View(this){
            protected void onDraw(Canvas canvas){
                Paint p=new Paint(Paint.ANTI_ALIAS_FLAG);p.setColor(0xff8ceacb);p.setStrokeWidth(dp(2));p.setStyle(Paint.Style.STROKE);
                Path path=new Path();float w=getWidth(),y=getHeight()/2f;
                path.moveTo(0,y);path.lineTo(.26f*w,y);path.lineTo(.33f*w,y*.6f);path.lineTo(.4f*w,y*1.6f);
                path.lineTo(.47f*w,2);path.lineTo(.52f*w,y*1.9f);path.lineTo(.6f*w,y);path.lineTo(w,y);canvas.drawPath(path,p);
            }
        };
        h.addView(pulse,new LinearLayout.LayoutParams(-1,dp(30)));
        if(ValueAnimator.areAnimatorsEnabled()){pulse.setPivotX(0);pulse.setScaleX(0);pulse.animate().scaleX(1).setDuration(680).start();}
    }
    void reset(int index){
        page=index;body.removeAllViews();scroll.scrollTo(0,0);nav.removeAllViews();
        if(data.has("profile")){
            String[] tabs={"المختبرات","مواعيدي","صحتي"};
            for(int i=0;i<3;i++){
                final int n=i;Button b=new Button(this);b.setText(tabs[i]);b.setTextSize(14);
                b.setTextColor(index==i?WHITE:GREEN);b.setBackground(paint(index==i?GREEN:MINT,14));
                b.setOnClickListener(v->{if(!busy)show(n);});nav.addView(b,new LinearLayout.LayoutParams(0,-2,1));
            }
        }
        if(ValueAnimator.areAnimatorsEnabled()){
            body.setTranslationY(dp(13));body.setAlpha(.25f);
            body.animate().translationY(0).alpha(1).setDuration(260).setInterpolator(new DecelerateInterpolator()).start();
        }
    }
    @Override public void onCreate(Bundle b){
        super.onCreate(b);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setBackgroundColor(PALE);
        root.setImportantForAutofill(View.IMPORTANT_FOR_AUTOFILL_NO_EXCLUDE_DESCENDANTS);
        root.setOnApplyWindowInsetsListener((v,in)->{v.setPadding(dp(14)+in.getSystemWindowInsetLeft(),in.getSystemWindowInsetTop(),dp(14)+in.getSystemWindowInsetRight(),in.getSystemWindowInsetBottom());return in;});
        notice=text(root,"نسخة محلية  •  بيانات وهمية فقط",12,GRAY);notice.setGravity(Gravity.CENTER);
        scroll=new ScrollView(this);body=new LinearLayout(this);body.setOrientation(LinearLayout.VERTICAL);
        scroll.addView(body);root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
        nav=new LinearLayout(this);put(root,nav);setContentView(root);
        NotificationChannel ch=new NotificationChannel(CHANNEL,"تحديث الزيارة",NotificationManager.IMPORTANCE_DEFAULT);
        ch.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);
        getSystemService(NotificationManager.class).createNotificationChannel(ch);
        pairing();
    }
    void pairing(){
        link.clear();notice.setOnClickListener(null);stopGps();here=null;reset(-1);hero("أهلاً بيك","اربط هاتفك بالنسخة المحلية عبر USB");
        LinearLayout c=box(body,WHITE);
        text(c,"شغّل PAIR-ANDROID.cmd على الحاسبة وأدخل الرمز المؤقت. الربط مخصص للمريض فقط.",15,GRAY);
        EditText code=field(c,"رمز الاقتران",InputType.TYPE_CLASS_NUMBER|InputType.TYPE_NUMBER_VARIATION_PASSWORD,10);
        button(c,"ربط الجهاز",()->{String value=val(code);if(value.length()!=10){toast("أدخل الأرقام العشرة");return;}request(()->link.pair(value),0);});
    }
    void auth(boolean signup){
        reset(-1);hero(signup?"إنشاء حساب":"دخول المريض","حجوزاتك ونتائجك في مكان واحد");
        LinearLayout c=box(body,WHITE);
        EditText name=signup?field(c,"الاسم الكامل",1,100):null;
        EditText birth=signup?field(c,"تاريخ الميلاد",1,10):null;
        if(signup){
            birth.setFocusable(false);birth.setOnClickListener(v->{
                DatePickerDialog dialog=new DatePickerDialog(this,(d,y,m,day)->birth.setText(String.format(Locale.US,"%04d-%02d-%02d",y,m+1,day)),2000,0,1);
                dialog.getDatePicker().setMaxDate(System.currentTimeMillis());dialog.show();
            });
        }
        EditText phone=field(c,"الموبايل العراقي · 07",InputType.TYPE_CLASS_PHONE,11);
        EditText password=field(c,"كلمة المرور · 10 أحرف على الأقل",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_VARIATION_PASSWORD,64);
        CheckBox agree=signup?check(c,"أوافق على حفظ الاسم والميلاد والهاتف محلياً ومشاركتها عند الحجز مع المختبر المختار. لا يوجد تحقق SMS ولا ربط تلقائي بملفات قديمة."):null;
        button(c,signup?"إنشاء حساب":"دخول",()->{
            Map<String,String> f=form(signup?"signup":"login");
            if(signup){if(!agree.isChecked()){toast("راجع الموافقة أولاً");return;}f.put("name",val(name));f.put("birth",val(birth));f.put("agree","1");}
            f.put("phone",val(phone));f.put("password",password.getText().toString());send(f,0);
        });
        button(c,signup?"لدي حساب":"حساب جديد",()->auth(!signup)).setBackground(paint(INK,14));
    }
    Map<String,String> form(String action){Map<String,String> f=new HashMap<>();f.put("action",action);return f;}
    void send(Map<String,String> f,int to){request(()->link.submit(f),to);}
    void request(Callable<JSONObject> call,int to){
        if(busy)return;busy=true;notice.setText("جارٍ الاتصال…");
        io.execute(()->{
            try{
                JSONObject reply=call.call();
                ui.post(()->{
                    if(isDestroyed())return;
                    busy=false;notice.setText("نسخة محلية  •  بيانات وهمية فقط");
                    if(reply.has("report")){report(reply.optJSONObject("report"));return;}
                    data=reply;
                    if(!str(reply,"message").isEmpty())toast(str(reply,"message"));
                    if(!data.has("profile")){stopWatch();here=null;auth(false);}
                    else{show(to);watch();syncPush();}
                });
            }catch(Exception ex){
                ui.post(()->{
                    busy=false;if(isDestroyed())return;
                    notice.setText("تعذّر الاتصال · تحقق من الربط");
                    if(ex instanceof SecurityException){stopWatch();link.clear();data=new JSONObject();here=null;pairing();}
                    toast("تحقق من الاتصال أو صلاحية الرمز والطلب");
                });
            }
        });
    }
    void show(int n){
        if(n==1)visits();else if(n==2)health();else labs();
    }
    double distance(JSONObject lab){
        JSONObject pin=lab.optJSONObject("pin");
        if(here==null||pin==null)return Double.POSITIVE_INFINITY;
        float[] r=new float[1];Location.distanceBetween(here.getLatitude(),here.getLongitude(),pin.optDouble("lat"),pin.optDouble("lng"),r);return r[0]/1000;
    }
    void labs(){
        reset(0);hero("هلا "+str(data.optJSONObject("profile"),"full_name").split(" ")[0],"اختَر المختبر وموعدك بتوقيت بغداد");
        EditText query=field(body,"ابحث بالمنطقة، المختبر أو التحليل",1,90);
        button(body,here==null?"◎  الأقرب إليّ":"العودة لترتيب الباقات ومسح موقعي",()->{if(here!=null){here=null;labs();}else locate();});
        text(body,here==null?"ترتيب الباقات · الموقع اختياري ويُحسب على جهازك":"الأقرب أولاً · مسافة مباشرة تقريبية",13,GRAY);
        LinearLayout holder=new LinearLayout(this);holder.setOrientation(LinearLayout.VERTICAL);put(body,holder);
        JSONArray labs=data.optJSONArray("labs");List<JSONObject> sorted=new ArrayList<>();
        for(int i=0;i<labs.length();i++)sorted.add(at(labs,i));
        if(here!=null)sorted.sort(Comparator.comparingDouble(this::distance));
        Runnable render=()->{
            holder.removeAllViews();
            for(JSONObject lab:sorted){
                JSONArray tests=lab.optJSONArray("tests");
                String searchable=str(lab,"name")+" "+str(lab,"place");
                for(int i=0;i<tests.length();i++)searchable+=" "+str(at(tests,i),"code")+" "+str(at(tests,i),"title");
                if(!searchable.toLowerCase(Locale.ROOT).contains(val(query).toLowerCase(Locale.ROOT)))continue;
                LinearLayout c=box(holder,WHITE);
                text(c,str(lab,"plan")+"   /   "+str(lab,"place"),13,GREEN);text(c,str(lab,"name"),20,INK);
                if(here!=null)text(c,Double.isFinite(distance(lab))?String.format(Locale.US,"%.1f كم",distance(lab)):"لم يُنشر الموقع",14,GRAY);
                int slots=lab.optJSONArray("slots").length();
                if(slots>0&&tests.length()>0)button(c,"اختيار التحاليل   ·   "+slots+" موعد",()->book(lab));
                else text(c,"لا تتوفر مواعيد حالياً",14,GRAY);
            }
            if(holder.getChildCount()==0)text(holder,"لا توجد مختبرات مطابقة",16,GRAY);
        };
        query.addTextChangedListener(new TextWatcher(){
            public void beforeTextChanged(CharSequence c,int s,int n,int a){}
            public void onTextChanged(CharSequence c,int s,int b,int n){}
            public void afterTextChanged(Editable e){render.run();}
        });
        render.run();button(body,"تحديث المختبرات",()->request(link::load,0));
    }
    void book(JSONObject lab){
        reset(3);hero(str(lab,"name"),str(lab,"place"));
        LinearLayout c=box(body,WHITE);
        text(c,"الموعد · بتوقيت بغداد",16,INK);
        Spinner slot=new Spinner(this);List<String> times=new ArrayList<>();JSONArray a=lab.optJSONArray("slots");
        for(int i=0;i<a.length();i++)times.add(a.optString(i));
        slot.setAdapter(new ArrayAdapter<>(this,android.R.layout.simple_spinner_dropdown_item,times));put(c,slot);
        JSONArray tests=lab.optJSONArray("tests");List<CheckBox> selected=new ArrayList<>();
        for(int i=0;i<tests.length();i++){
            JSONObject t=at(tests,i);selected.add(check(c,str(t,"code")+" · "+str(t,"title")+"\n"+money(t.optLong("price"))));
        }
        TextView total=text(c,"المجموع 0 د.ع",18,GREEN);
        for(CheckBox box:selected)box.setOnCheckedChangeListener((v,on)->{
            long sum=0;for(int i=0;i<selected.size();i++)if(selected.get(i).isChecked())sum+=at(tests,i).optLong("price");
            total.setText("المجموع "+money(sum));
        });
        text(c,lab.optBoolean("delivery")?"التقرير متاح بعد إصداره":"استلام التقرير من المختبر",14,GRAY);
        CheckBox agree=check(c,"أوافق على مشاركة بياناتي مع المختبر وربط الطلب والتقرير بالحساب");
        button(c,"إرسال طلب الحجز",()->{
            Map<String,String> f=form("book");
            for(int i=0;i<selected.size();i++)if(selected.get(i).isChecked()){
                JSONObject t=at(tests,i);f.put("tests["+t.optInt("item")+"]",str(t,"revision"));
            }
            if(f.size()<2||!agree.isChecked()){toast("اختر التحاليل وراجع الموافقة");return;}
            f.put("org",str(lab,"id"));f.put("token",str(lab,"token"));f.put("time",slot.getSelectedItem().toString());f.put("consent","1");send(f,1);
        });
    }
    void visits(){
        reset(1);hero("مواعيدي","المواعيد والطلبات والتقارير الصادرة");
        button(body,"تحديث الآن",()->request(link::load,1));
        JSONArray visits=data.optJSONArray("visits");
        if(visits.length()==0)text(body,"ما عندك حجوزات بعد",17,GRAY);
        for(int i=0;i<visits.length();i++){
            JSONObject v=at(visits,i);LinearLayout c=box(body,WHITE);
            String state=switch(str(v,"state")){
                case "confirmed" -> "مؤكد";
                case "declined" -> "اعتذر المختبر";
                case "cancelled" -> "ملغي";
                case "arrived" -> "تم فتح الطلب";
                default -> "بانتظار التأكيد";
            };
            if(v.optBoolean("received"))state="استُلمت العينة";
            if(v.optBoolean("ready"))state="التقرير جاهز";
            text(c,state,15,GREEN);text(c,str(v,"lab"),20,INK);text(c,str(v,"time"),16,GRAY);
            JSONArray tests=v.optJSONArray("tests");long sum=0;
            for(int j=0;j<tests.length();j++){JSONObject t=at(tests,j);sum+=t.optLong("price");text(c,str(t,"code")+" · "+str(t,"title"),14,GRAY);}
            text(c,money(sum),17,INK);
            if(!v.isNull("pin"))button(c,"عرض رمز الحضور",()->{
                AlertDialog dialog=new AlertDialog.Builder(this).setTitle("للاستقبال فقط").setMessage(str(v,"pin")).setPositiveButton("إغلاق",null).create();
                dialog.getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);dialog.show();
            });
            if(v.optBoolean("cancel"))button(c,"إلغاء الحجز",()->confirm("إلغاء هذا الحجز؟",()->{
                Map<String,String> f=form("cancel");f.put("booking",str(v,"id"));send(f,1);
            })).setBackground(paint(0xff983d39,14));
            if(v.optBoolean("report"))openReport(c,v);
            else if(v.optBoolean("ready"))text(c,"راجع المختبر لاستلام التقرير",14,GRAY);
        }
    }
    void confirm(String title,Runnable yes){
        new AlertDialog.Builder(this).setMessage(title).setNegativeButton("تراجع",null).setPositiveButton("تأكيد",(d,i)->yes.run()).show();
    }
    void openReport(LinearLayout c,JSONObject v){
        button(c,"عرض التقرير",()->{Map<String,String> f=form("report");f.put("booking",str(v,"id"));send(f,1);});
    }
    void report(JSONObject report){
        reset(4);hero(str(report,"lab"),"نسخة تجريبية غير صالحة للاستخدام الطبي");
        text(body,str(report,"patient"),20,INK);text(body,str(report,"serial"),13,GRAY);
        JSONArray tests=report.optJSONArray("tests");
        for(int i=0;i<tests.length();i++){
            JSONObject test=at(tests,i);LinearLayout c=box(body,WHITE);
            text(c,str(test,"department"),13,GREEN);text(c,str(test,"title")+" · "+str(test,"code"),18,INK);
            JSONArray rows=test.optJSONArray("rows");
            for(int n=0;n<rows.length();n++){
                JSONObject row=at(rows,n);text(c,str(row,"label"),15,GRAY);
                text(c,str(row,"value")+" "+str(row,"unit"),19,GREEN);
                if(!str(row,"range").isEmpty())text(c,"المجال المرجعي · "+str(row,"range"),13,GRAY);
            }
        }
    }
    void health(){
        reset(2);JSONObject p=data.optJSONObject("profile"),h=data.optJSONObject("health");
        hero(str(p,"full_name"),str(p,"mobile")+"  ·  "+str(p,"birth"));
        button(body,"إعداد إشعارات الزيارة",this::notifications);
        LinearLayout c=box(body,WHITE);
        text(c,"ملاحظاتي الصحية",20,INK);text(c,"اختيارية ومشفّرة على الخادم. لا تُرسل للمختبر ولا تُستخدم لاتخاذ قرار طبي. استخدم بيانات وهمية.",14,GRAY);
        String[] keys={"allergies","medications","conditions","contact"},labels={"الحساسية","الأدوية","الحالات الصحية","جهة اتصال للطوارئ"};
        EditText[] fields=new EditText[4];
        for(int i=0;i<4;i++){
            text(c,labels[i],14,GREEN);fields[i]=field(c,"اختياري",InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS,i==3?80:300);
            fields[i].setText(str(h,keys[i]));
        }
        button(c,"حفظ الملاحظات",()->{
            Map<String,String> f=form("saveHealth");f.put("revision",str(data,"revision"));
            for(int i=0;i<4;i++)f.put(keys[i],val(fields[i]));send(f,2);
        });
        button(c,"مسح الملاحظات",()->confirm("مسح الملاحظات الشخصية فقط؟",()->{
            Map<String,String> f=form("clearHealth");f.put("revision",str(data,"revision"));send(f,2);
        })).setBackground(paint(INK,14));
        text(body,"تقاريري",20,INK);JSONArray vs=data.optJSONArray("visits");int count=0;
        for(int i=0;i<vs.length();i++){JSONObject v=at(vs,i);if(!v.optBoolean("report"))continue;
            count++;LinearLayout card=box(body,WHITE);text(card,str(v,"lab")+" · "+str(v,"time"),16,INK);openReport(card,v);}
        if(count==0)text(body,"لا توجد تقارير متاحة بعد",14,GRAY);
        button(body,"تسجيل الخروج",()->{
            stopWatch();here=null;stopGps();data=new JSONObject();reset(-1);busy=true;
            notice.setOnClickListener(null);notice.setText("تسجيل الخروج…");
            io.execute(()->{
                try{link.submit(form("logout"));}catch(Exception ignored){}finally{link.clear();}
                ui.post(()->{if(!isDestroyed()){busy=false;notice.setText("انتهت الجلسة المحلية");pairing();}});
            });
        }).setBackground(paint(INK,14));
    }
    boolean granted(String p){return checkSelfPermission(p)==PackageManager.PERMISSION_GRANTED;}
    @SuppressWarnings("MissingPermission") void locate(){
        boolean fine=granted(Manifest.permission.ACCESS_FINE_LOCATION);
        if(!fine&&!granted(Manifest.permission.ACCESS_COARSE_LOCATION)){
            requestPermissions(new String[]{Manifest.permission.ACCESS_COARSE_LOCATION,Manifest.permission.ACCESS_FINE_LOCATION},5);return;
        }
        LocationManager manager=getSystemService(LocationManager.class);stopGps();
        try{
            String provider=fine&&manager.isProviderEnabled(LocationManager.GPS_PROVIDER)?LocationManager.GPS_PROVIDER:LocationManager.NETWORK_PROVIDER;
            if(!manager.isProviderEnabled(provider)){toast("فعّل الموقع أو ابحث باسم المنطقة");return;}
            notice.setText("جارٍ تحديد الموقع…");
            locator=new LocationListener(){
                public void onLocationChanged(Location l){
                    if(locator!=this)return;
                    stopGps();here=l;notice.setText("موقع تقريبي · لا يُرفع للخادم");if(page==0)labs();
                }
                public void onStatusChanged(String p,int s,Bundle e){}
                public void onProviderEnabled(String p){}
                public void onProviderDisabled(String p){stopGps();}
            };
            LocationListener pending=locator;
            manager.requestSingleUpdate(provider,locator,Looper.getMainLooper());
            ui.postDelayed(()->{if(locator==pending){stopGps();notice.setText("تعذر التقاط الموقع · ابحث بالمنطقة");}},25000);
        }catch(RuntimeException e){stopGps();toast("الموقع غير متاح");}
    }
    void stopGps(){
        if(locator!=null){try{getSystemService(LocationManager.class).removeUpdates(locator);}catch(RuntimeException ignored){}locator=null;}
    }
    void syncPush(){
        if(!data.has("profile") || !getSystemService(NotificationManager.class).areNotificationsEnabled())return;
        Cloud.token(token->{
            long run=epoch.get();
            if(!watching || isDestroyed())return;
            io.execute(()->{
                if(epoch.get()!=run)return;
                try{link.register(token);}catch(Exception ignored){}
            });
        });
    }
    void notifications(){
        if(Build.VERSION.SDK_INT>=33&&!granted(Manifest.permission.POST_NOTIFICATIONS)){
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS},6);return;
        }
        startActivity(new Intent(android.provider.Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(android.provider.Settings.EXTRA_APP_PACKAGE,getPackageName()));
    }
    @Override public void onRequestPermissionsResult(int code,String[] perms,int[] results){
        super.onRequestPermissionsResult(code,perms,results);
        if(code==5){
            if(granted(Manifest.permission.ACCESS_FINE_LOCATION)||granted(Manifest.permission.ACCESS_COARSE_LOCATION))locate();
            else toast("تقدر تبحث يدوياً بدون موقع");
        }
        if(code==6)syncPush();
        if(code==6)toast(granted(Manifest.permission.POST_NOTIFICATIONS)?"فُعّلت تنبيهات الزيارة":"تبقى التحديثات داخل التطبيق");
    }
    void stopWatch(){epoch.incrementAndGet();watching=false;getSystemService(NotificationManager.class).cancelAll();}
    void watch(){
        if(watching)return;watching=true;
        long run=epoch.incrementAndGet();
        events.execute(()->{
            int last=-1;
            while(epoch.get()==run&&!Thread.currentThread().isInterrupted()){
                try{
                    int v=link.watch(last);
                    if(last>=0&&last!=v)ui.post(()->{if(epoch.get()==run&&!isDestroyed())signal();});
                    last=v;
                }catch(SecurityException e){ui.post(()->{if(epoch.get()==run){stopWatch();data=new JSONObject();here=null;pairing();}});return;}
                catch(Exception e){try{Thread.sleep(4000);}catch(InterruptedException stop){return;}}
            }
        });
    }
    @SuppressWarnings("MissingPermission") void signal(){
        notice.setText("تحديث جديد • اضغط لعرض المواعيد");
        notice.setOnClickListener(v->{if(!busy&&data.has("profile"))request(link::load,1);});
        if(page==1&&!busy)request(link::load,1);
        if(Build.VERSION.SDK_INT>=33&&!granted(Manifest.permission.POST_NOTIFICATIONS))return;
        PendingIntent open=PendingIntent.getActivity(this,0,new Intent(this,MainActivity.class).setAction("iq.li.care.UPDATES"),PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
        Notification n=new Notification.Builder(this,CHANNEL).setSmallIcon(R.drawable.pulse).setContentTitle("LI Care")
            .setContentText("تحديث جديد داخل التطبيق").setVisibility(Notification.VISIBILITY_PRIVATE)
            .setContentIntent(open).setAutoCancel(true).build();
        getSystemService(NotificationManager.class).notify(26,n);
    }
    @Override protected void onNewIntent(Intent intent){
        super.onNewIntent(intent);if(data.has("profile")&&!busy&&"iq.li.care.UPDATES".equals(intent.getAction()))request(link::load,1);
    }
    @Override public void onBackPressed(){if(page==3)labs();else if(page==4)visits();else super.onBackPressed();}
    private long hiddenSince=0;
    @Override protected void onStop(){hiddenSince=SystemClock.elapsedRealtime();stopGps();super.onStop();}
    @Override protected void onStart(){
        super.onStart();
        if(hiddenSince>0 && SystemClock.elapsedRealtime()-hiddenSince>120000 && data.has("profile")){
            stopWatch();data=new JSONObject();link.clear();recreate();
        }
        hiddenSince=0;
    }
    @Override protected void onDestroy(){
        stopWatch();io.shutdownNow();events.shutdownNow();ui.removeCallbacksAndMessages(null);super.onDestroy();
    }
}
