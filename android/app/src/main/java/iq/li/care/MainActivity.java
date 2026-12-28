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
    static final int INK=0xff152e42,GREEN=0xff006b61,MINT=0xffdaf8ee,PALE=0xfff2f6fa,GRAY=0xff456476,WHITE=Color.WHITE;
    static final String CHANNEL="care-events";
    JSONObject data=new JSONObject();
    LinearLayout root,body,nav;
    ScrollView scroll;
    TextView notice;
    Location here;
    LocationListener locator;
    boolean busy=false,watching=false;
    int page=0;
    boolean english;
    Button language;
    Runnable redraw;
    String tr(String ar,String en){return english?en:ar;}
    void direction(){
        root.setLayoutDirection(english?View.LAYOUT_DIRECTION_LTR:View.LAYOUT_DIRECTION_RTL);
        language.setText(tr("English","العربية"));
        NotificationChannel ch=new NotificationChannel(CHANNEL,tr("تحديث الزيارة","Visit updates"),NotificationManager.IMPORTANCE_DEFAULT);
        ch.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);
        getSystemService(NotificationManager.class).createNotificationChannel(ch);
    }
    void controls(View v,List<View> out){
        if(v instanceof EditText || v instanceof CheckBox || v instanceof Spinner)out.add(v);
        else if(v instanceof ViewGroup group)
            for(int i=0;i<group.getChildCount();i++)controls(group.getChildAt(i),out);
    }
    void switchLanguage(){
        if(busy || redraw==null)return;
        // Hold unsent input only for this synchronous view replacement.
        List<View> old=new ArrayList<>(), fresh=new ArrayList<>();
        controls(body,old);
        int y=scroll.getScrollY();
        english=!english;
        getSharedPreferences("appearance",MODE_PRIVATE).edit().putBoolean("english",english).apply();
        direction();
        notice.setText(tr("نسخة محلية  •  بيانات وهمية فقط","Local preview  •  Fictional data only"));
        redraw.run();
        controls(body,fresh);
        if(old.size()==fresh.size())for(int i=0;i<old.size();i++){
            View source=old.get(i),target=fresh.get(i);
            if(source instanceof EditText src && target instanceof EditText dst)dst.setText(src.getText().toString());
            if(source instanceof CheckBox src && target instanceof CheckBox dst)dst.setChecked(src.isChecked());
            if(source instanceof Spinner src && target instanceof Spinner dst)dst.setSelection(src.getSelectedItemPosition());
        }
        scroll.post(()->scroll.scrollTo(0,y));
    }
    int dp(int n){return Math.round(getResources().getDisplayMetrics().density*n);}
    String str(JSONObject j,String k){return j==null||j.isNull(k)?"":j.optString(k);}
    JSONObject at(JSONArray list,int i){return list.optJSONObject(i);}
    String money(long v){return String.format(Locale.US,tr("%,d د.ع","%,d IQD"),v);}
    String serverMessage(String source){
        if(!english)return source;
        return switch(source){
            case "تم تسجيل الخروج." -> "Signed out.";
            case "سجّل الدخول من جديد." -> "Sign in again.";
            case "تحقق من الاسم والميلاد ورقم الهاتف وكلمة المرور والموافقة." -> "Check your name, birth date, phone, password and consent.";
            case "محاولات كثيرة. انتظر دقيقة ثم حاول مجدداً." -> "Too many attempts. Try again in a minute.";
            case "تعذّر الدخول أو إنشاء الحساب. راجع بياناتك." -> "Could not sign in or create account. Check your details.";
            case "أهلاً بك في تطبيق المريض." -> "Welcome to LI Care.";
            case "اختر الموعد والتحاليل وأكّد الموافقة." -> "Select a time and tests and confirm consent.";
            case "الموعد لم يعد متاحاً أو اكتمل رصيد الشهر." -> "Slot unavailable or monthly capacity reached.";
            case "سبق تسجيل الطلب أو لديك حجز بنفس الموعد." -> "Request already registered or time already booked.";
            case "تغيّر دليل التحاليل. راجع الأسعار مجدداً." -> "Test catalogue updated. Review prices again.";
            case "وصل الحجز إلى المختبر بانتظار التأكيد." -> "Booking sent. Awaiting laboratory confirmation.";
            case "أُلغي الحجز وتحرر الموعد." -> "Booking cancelled and slot released.";
            case "لا يمكن إلغاء هذا الموعد." -> "This booking cannot be cancelled.";
            case "راجع الحقول وأحدث إصدار للملف." -> "Review the fields and latest record version.";
            case "مُسحت الملاحظات الشخصية." -> "Personal notes cleared.";
            case "حُفظ الملف الصحي." -> "Health record saved.";
            default -> source;
        };
    }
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
        v.setPadding(dp(16),dp(12),dp(16),dp(12));v.setBackground(paint(color,21));
        if(color==WHITE)v.setElevation(dp(2));
        return put(p,v);
    }
    TextView text(LinearLayout p,String s,int size,int color){
        TextView t=new TextView(this);t.setText(s);t.setTextSize(size);t.setTextColor(color);
        t.setTextDirection(english?View.TEXT_DIRECTION_FIRST_STRONG_LTR:View.TEXT_DIRECTION_FIRST_STRONG_RTL);t.setGravity(Gravity.START);
        if(size>=18)t.setTypeface(Typeface.DEFAULT_BOLD);return put(p,t);
    }
    Button button(LinearLayout p,String s,Runnable action){
        Button b=new Button(this);b.setText(s);b.setAllCaps(false);b.setTextColor(WHITE);b.setTextSize(15);
        b.setMinHeight(dp(48));
        b.setBackground(new android.graphics.drawable.RippleDrawable(
            android.content.res.ColorStateList.valueOf(0x44ffffff),paint(GREEN,14),null));
        b.setOnClickListener(v->{if(!busy)action.run();});return put(p,b);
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
        GradientDrawable bg=new GradientDrawable(GradientDrawable.Orientation.TL_BR,new int[]{0xff112941,0xff093b4a,0xff00685d});
        bg.setCornerRadius(dp(24));h.setBackground(bg);
        text(h,tr("LI  +   /   CARE                       العراق","LI  +   /   CARE     ·     IRAQ"),13,0xff9df2d9);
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
        if(index!=0)stopGps();
        page=index;body.removeAllViews();scroll.scrollTo(0,0);nav.removeAllViews();
        if(data.has("profile")){
            String[] tabs={tr("المختبرات","Labs"),tr("مواعيدي","Visits"),tr("صحتي","Health")};
            for(int i=0;i<3;i++){
                final int n=i;Button b=new Button(this);b.setText(tabs[i]);b.setTextSize(14);
                b.setAllCaps(false);b.setSelected(index==i);
                if(index==i && ValueAnimator.areAnimatorsEnabled()){
                    b.setScaleX(.94f);b.setScaleY(.94f);
                    b.animate().scaleX(1).scaleY(1).setDuration(220).setInterpolator(new DecelerateInterpolator()).start();
                }
                b.setTextColor(index==i?WHITE:GREEN);b.setBackground(paint(index==i?GREEN:MINT,14));
                b.setOnClickListener(v->{if(!busy)show(n);});nav.addView(b,new LinearLayout.LayoutParams(0,-2,1));
            }
        }
        if(ValueAnimator.areAnimatorsEnabled()){
            body.setTranslationY(dp(13));body.setAlpha(.25f);
            body.animate().cancel();body.animate().translationY(0).alpha(1).setDuration(260).setInterpolator(new DecelerateInterpolator()).start();
        }
    }
    @Override public void onCreate(Bundle b){
        super.onCreate(b);
        english=getSharedPreferences("appearance",MODE_PRIVATE).getBoolean("english",false);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);
        root=new LinearLayout(this);root.setOrientation(LinearLayout.VERTICAL);root.setLayoutDirection(View.LAYOUT_DIRECTION_RTL);root.setBackgroundColor(PALE);
        root.setImportantForAutofill(View.IMPORTANT_FOR_AUTOFILL_NO_EXCLUDE_DESCENDANTS);
        root.setOnApplyWindowInsetsListener((v,in)->{v.setPadding(dp(14)+in.getSystemWindowInsetLeft(),in.getSystemWindowInsetTop(),dp(14)+in.getSystemWindowInsetRight(),in.getSystemWindowInsetBottom());return in;});
        LinearLayout bar=new LinearLayout(this);
        bar.setGravity(Gravity.CENTER_VERTICAL);put(root,bar);
        language=new Button(this);language.setAllCaps(false);language.setTextColor(GREEN);
        language.setBackground(paint(MINT,16));language.setOnClickListener(v->switchLanguage());
        notice=text(bar,tr("نسخة محلية  •  بيانات وهمية فقط","Local preview  •  Fictional data only"),12,GRAY);notice.setGravity(Gravity.START);
        notice.setLayoutParams(new LinearLayout.LayoutParams(0,-2,1));
        bar.addView(language,new LinearLayout.LayoutParams(dp(90),dp(46)));direction();
        scroll=new ScrollView(this);body=new LinearLayout(this);body.setOrientation(LinearLayout.VERTICAL);
        scroll.addView(body);root.addView(scroll,new LinearLayout.LayoutParams(-1,0,1));
        nav=new LinearLayout(this);put(root,nav);setContentView(root);

        pairing();
    }
    void pairing(){
        busy=false;redraw=this::pairing;
        link.clear();notice.setOnClickListener(null);stopGps();here=null;reset(-1);hero(tr("أهلاً بيك","Welcome"),tr("اربط هاتفك بالنسخة المحلية عبر USB","Connect your phone to the local workspace via USB"));
        LinearLayout c=box(body,WHITE);
        text(c,tr("شغّل PAIR-ANDROID.cmd على الحاسبة وأدخل الرمز المؤقت. الربط مخصص للمريض فقط.","Run PAIR-ANDROID.cmd on your computer and enter the temporary code. Pairing is for patient access only."),15,GRAY);
        EditText code=field(c,tr("رمز الاقتران","Pairing code"),InputType.TYPE_CLASS_NUMBER|InputType.TYPE_NUMBER_VARIATION_PASSWORD,10);
        button(c,tr("ربط الجهاز","Pair device"),()->{String value=val(code);if(value.length()!=10){toast(tr("أدخل الأرقام العشرة","Enter all ten digits"));return;}request(()->link.pair(value),0);});
    }
    void auth(boolean signup){
        redraw=()->auth(signup);
        reset(-1);hero(signup?tr("إنشاء حساب","Create account"):tr("دخول المريض","Patient sign-in"),tr("حجوزاتك ونتائجك في مكان واحد","Your bookings and results in one place"));
        LinearLayout c=box(body,WHITE);
        EditText name=signup?field(c,tr("الاسم الكامل","Full name"),1,100):null;
        EditText birth=signup?field(c,tr("تاريخ الميلاد","Date of birth"),1,10):null;
        if(signup){
            birth.setFocusable(false);birth.setOnClickListener(v->{
                DatePickerDialog dialog=new DatePickerDialog(this,(d,y,m,day)->birth.setText(String.format(Locale.US,"%04d-%02d-%02d",y,m+1,day)),2000,0,1);
                dialog.getDatePicker().setMaxDate(System.currentTimeMillis());dialog.show();
            });
        }
        EditText phone=field(c,tr("الموبايل العراقي · 07","Iraqi mobile · 07"),InputType.TYPE_CLASS_PHONE,18);
        EditText password=field(c,tr("كلمة المرور · 10 أحرف على الأقل","Password · At least 10 characters"),InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_VARIATION_PASSWORD,64);
        CheckBox agree=signup?check(c,tr("أوافق على حفظ الاسم والميلاد والهاتف محلياً ومشاركتها عند الحجز مع المختبر المختار. لا يوجد تحقق SMS ولا ربط تلقائي بملفات قديمة.","I agree to local storage of my name, date of birth and phone, and sharing them with the selected lab when booking. No SMS verification or automatic linking to earlier records.")):null;
        button(c,signup?tr("إنشاء حساب","Create account"):tr("دخول","Sign in"),()->{
            Map<String,String> f=form(signup?"signup":"login");
            if(signup){if(!agree.isChecked()){toast(tr("راجع الموافقة أولاً","Review consent first"));return;}f.put("name",val(name));f.put("birth",val(birth));f.put("agree","1");}
            f.put("phone",val(phone));f.put("password",password.getText().toString());send(f,0);
        });
        button(c,signup?tr("لدي حساب","I have an account"):tr("حساب جديد","New account"),()->auth(!signup)).setBackground(paint(INK,14));
    }
    Map<String,String> form(String action){Map<String,String> f=new HashMap<>();f.put("action",action);return f;}
    void send(Map<String,String> f,int to){request(()->link.submit(f),to);}
    void request(Callable<JSONObject> call,int to){
        final long session=epoch.get();
        if(busy)return;busy=true;notice.setText(tr("جارٍ الاتصال…","Connecting…"));
        io.execute(()->{
            try{
                JSONObject reply=call.call();
                ui.post(()->{
                    if(isDestroyed()||epoch.get()!=session)return;
                    busy=false;notice.setText(tr("نسخة محلية  •  بيانات وهمية فقط","Local preview  •  Fictional data only"));
                    if(reply.has("report")){report(reply.optJSONObject("report"));return;}
                    data=reply;
                    if(!str(reply,"message").isEmpty())toast(serverMessage(str(reply,"message")));
                    if(!data.has("profile")){stopWatch();here=null;notice.setOnClickListener(null);auth(false);}
                    else{show(to);watch();syncPush();}
                });
            }catch(Exception ex){
                ui.post(()->{
                    if(isDestroyed()||epoch.get()!=session)return;
                    busy=false;
                    notice.setText(tr("تعذّر الاتصال · تحقق من الربط","Connection failed · Check pairing"));
                    if(ex instanceof SecurityException){stopWatch();link.clear();data=new JSONObject();here=null;pairing();}
                    toast(tr("تحقق من الاتصال أو صلاحية الرمز والطلب","Check the connection, code and request"));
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
        redraw=this::labs;
        reset(0);hero(tr("هلا ","Hello, ")+str(data.optJSONObject("profile"),"full_name").split(" ")[0],tr("اختَر المختبر وموعدك بتوقيت بغداد","Choose a lab and time · Baghdad time"));
        EditText query=field(body,tr("ابحث بالمنطقة، المختبر أو التحليل","Search by area, lab or test"),1,90);
        button(body,here==null?tr("◎  الأقرب إليّ","◎  Near me"):tr("العودة لترتيب الباقات ومسح موقعي","Clear location and restore plan ranking"),()->{if(here!=null){here=null;labs();}else locate();});
        text(body,here==null?tr("ترتيب الباقات · الموقع اختياري ويُحسب على جهازك","Plan ranking · Optional distance calculated on this device"):tr("الأقرب أولاً · مسافة مباشرة تقريبية","Nearest first · Approximate straight-line distance"),13,GRAY);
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
                if(here!=null)text(c,Double.isFinite(distance(lab))?String.format(Locale.US,tr("%.1f كم","%.1f km"),distance(lab)):tr("لم يُنشر الموقع","Location unavailable"),14,GRAY);
                int slots=lab.optJSONArray("slots").length();
                if(slots>0&&tests.length()>0)button(c,tr("اختيار التحاليل   ·   ","Select tests   ·   ")+slots+tr(" موعد"," slots"),()->book(lab));
                else text(c,tr("لا تتوفر مواعيد حالياً","No appointments available"),14,GRAY);
            }
            if(holder.getChildCount()==0)text(holder,tr("لا توجد مختبرات مطابقة","No matching labs"),16,GRAY);
        };
        query.addTextChangedListener(new TextWatcher(){
            public void beforeTextChanged(CharSequence c,int s,int n,int a){}
            public void onTextChanged(CharSequence c,int s,int b,int n){}
            public void afterTextChanged(Editable e){render.run();}
        });
        render.run();button(body,tr("تحديث المختبرات","Refresh laboratories"),()->request(link::load,0));
    }
    void book(JSONObject lab){
        redraw=()->book(lab);
        reset(3);hero(str(lab,"name"),str(lab,"place"));
        LinearLayout c=box(body,WHITE);
        text(c,tr("الموعد · بتوقيت بغداد","Appointment · Baghdad time"),16,INK);
        Spinner slot=new Spinner(this);List<String> times=new ArrayList<>();JSONArray a=lab.optJSONArray("slots");
        for(int i=0;i<a.length();i++)times.add(a.optString(i));
        slot.setAdapter(new ArrayAdapter<>(this,android.R.layout.simple_spinner_dropdown_item,times));put(c,slot);
        text(c,tr("اختر من تحليل واحد إلى 12 تحليلاً لكل حجز.","Select 1 to 12 tests per booking."),14,GRAY);
        JSONArray tests=lab.optJSONArray("tests");List<CheckBox> selected=new ArrayList<>();
        for(int i=0;i<tests.length();i++){
            JSONObject t=at(tests,i);selected.add(check(c,str(t,"code")+" · "+str(t,"title")+"\n"+money(t.optLong("price"))));
        }
        TextView total=text(c,tr("المجموع 0 د.ع","Total 0 IQD"),18,GREEN);
        for(CheckBox box:selected)box.setOnCheckedChangeListener((v,on)->{
            int count=0;
            for(CheckBox option:selected)if(option.isChecked())count++;
            for(CheckBox option:selected)option.setEnabled(option.isChecked()||count<12);
            long sum=0;for(int i=0;i<selected.size();i++)if(selected.get(i).isChecked())sum+=at(tests,i).optLong("price");
            total.setText(tr("المجموع ","Total ")+money(sum));
        });
        text(c,lab.optBoolean("delivery")?tr("التقرير متاح بعد إصداره","Report available after issue"):tr("استلام التقرير من المختبر","Collect the report from the laboratory"),14,GRAY);
        CheckBox agree=check(c,tr("أوافق على مشاركة بياناتي مع المختبر وربط الطلب والتقرير بالحساب","I agree to share my details with the lab and link the order and report to my account"));
        button(c,tr("إرسال طلب الحجز","Request appointment"),()->{
            Map<String,String> f=form("book");
            for(int i=0;i<selected.size();i++)if(selected.get(i).isChecked()){
                JSONObject t=at(tests,i);f.put("tests["+t.optInt("item")+"]",str(t,"revision"));
            }
            if(f.size()<2||f.size()>13||!agree.isChecked()){toast(tr("اختر التحاليل وراجع الموافقة","Select tests and review consent"));return;}
            f.put("org",str(lab,"id"));f.put("token",str(lab,"token"));f.put("time",slot.getSelectedItem().toString());f.put("consent","1");send(f,1);
        });
    }
    void visits(){
        redraw=this::visits;
        reset(1);hero(tr("مواعيدي","Visits"),tr("المواعيد والطلبات والتقارير الصادرة","Appointments, orders and issued reports"));
        button(body,tr("تحديث الآن","Refresh now"),()->request(link::load,1));
        JSONArray visits=data.optJSONArray("visits");
        if(visits.length()==0)text(body,tr("ما عندك حجوزات بعد","No bookings yet"),17,GRAY);
        for(int i=0;i<visits.length();i++){
            JSONObject v=at(visits,i);LinearLayout c=box(body,WHITE);
            String state=switch(str(v,"state")){
                case "confirmed" -> tr("مؤكد","Confirmed");
                case "declined" -> tr("اعتذر المختبر","Declined by laboratory");
                case "cancelled" -> tr("ملغي","Cancelled");
                case "arrived" -> tr("تم فتح الطلب","Order opened");
                default -> tr("بانتظار التأكيد","Awaiting confirmation");
            };
            if(v.optBoolean("received"))state=tr("استُلمت العينة","Sample received");
            if(v.optBoolean("ready"))state=tr("التقرير جاهز","Report ready");
            text(c,state,15,GREEN);text(c,str(v,"lab"),20,INK);text(c,str(v,"time"),16,GRAY);
            JSONArray tests=v.optJSONArray("tests");long sum=0;
            for(int j=0;j<tests.length();j++){JSONObject t=at(tests,j);sum+=t.optLong("price");text(c,str(t,"code")+" · "+str(t,"title"),14,GRAY);}
            text(c,money(sum),17,INK);
            if(!v.isNull("pin"))button(c,tr("عرض رمز الحضور","Show check-in code"),()->{
                AlertDialog dialog=new AlertDialog.Builder(this).setTitle(tr("للاستقبال فقط","Reception only")).setMessage(str(v,"pin")).setPositiveButton(tr("إغلاق","Close"),null).create();
                dialog.getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);dialog.show();
            });
            if(v.optBoolean("cancel"))button(c,tr("إلغاء الحجز","Cancel booking"),()->confirm(tr("إلغاء هذا الحجز؟","Cancel this booking?"),()->{
                Map<String,String> f=form("cancel");f.put("booking",str(v,"id"));send(f,1);
            })).setBackground(paint(0xff983d39,14));
            if(v.optBoolean("report"))openReport(c,v);
            else if(v.optBoolean("ready"))text(c,tr("راجع المختبر لاستلام التقرير","Contact the laboratory to collect your report"),14,GRAY);
        }
    }
    void confirm(String title,Runnable yes){
        new AlertDialog.Builder(this).setMessage(title).setNegativeButton(tr("تراجع","Back"),null).setPositiveButton(tr("تأكيد","Confirm"),(d,i)->yes.run()).show();
    }
    void openReport(LinearLayout c,JSONObject v){
        button(c,tr("عرض التقرير","View report"),()->{Map<String,String> f=form("report");f.put("booking",str(v,"id"));send(f,1);});
    }
    void report(JSONObject report){
        redraw=()->report(report);
        reset(4);hero(str(report,"lab"),tr("نسخة تجريبية غير صالحة للاستخدام الطبي","Preview only · Not for clinical use"));
        LinearLayout identity=box(body,MINT);
        text(identity,tr("تقرير نتائج التحاليل","Laboratory report"),14,GREEN);
        text(identity,str(report,"patient"),20,INK);
        text(identity,str(report,"serial"),13,GRAY);
        JSONArray tests=report.optJSONArray("tests");
        for(int i=0;i<tests.length();i++){
            JSONObject test=at(tests,i);LinearLayout c=box(body,WHITE);
            if(i<6 && ValueAnimator.areAnimatorsEnabled()){
                c.setAlpha(0f);c.setTranslationY(dp(10));
                c.animate().alpha(1f).translationY(0).setStartDelay(45L*i).setDuration(290)
                    .setInterpolator(new DecelerateInterpolator()).start();
            }
            text(c,str(test,"department"),13,GREEN);text(c,str(test,"title")+" · "+str(test,"code"),18,INK);
            JSONArray rows=test.optJSONArray("rows");
            for(int n=0;n<rows.length();n++){
                if(n>0){
                    View rule=new View(this);rule.setBackgroundColor(PALE);
                    c.addView(rule,new LinearLayout.LayoutParams(-1,dp(2)));
                }
                JSONObject row=at(rows,n);text(c,str(row,"label"),15,GRAY);
                text(c,str(row,"value")+" "+str(row,"unit"),19,GREEN);
                if(!str(row,"range").isEmpty())text(c,tr("المجال المرجعي · ","Reference interval · ")+str(row,"range"),13,GRAY);
            }
        }
    }
    void health(){
        redraw=this::health;
        reset(2);JSONObject p=data.optJSONObject("profile"),h=data.optJSONObject("health");
        hero(str(p,"full_name"),str(p,"mobile")+"  ·  "+str(p,"birth"));
        button(body,tr("إعداد إشعارات الزيارة","Visit notification settings"),this::notifications);
        LinearLayout c=box(body,WHITE);
        text(c,tr("ملاحظاتي الصحية","My health notes"),20,INK);text(c,tr("اختيارية ومشفّرة على الخادم. لا تُرسل للمختبر ولا تُستخدم لاتخاذ قرار طبي. استخدم بيانات وهمية.","Optional and encrypted on the server. Not shared with the lab or used for clinical decisions. Enter fictional data only."),14,GRAY);
        String[] keys={"allergies","medications","conditions","contact"},labels={tr("الحساسية","Allergies"),tr("الأدوية","Medicines"),tr("الحالات الصحية","Health conditions"),tr("جهة اتصال للطوارئ","Emergency contact")};
        EditText[] fields=new EditText[4];
        for(int i=0;i<4;i++){
            text(c,labels[i],14,GREEN);fields[i]=field(c,tr("اختياري","Optional"),InputType.TYPE_CLASS_TEXT|InputType.TYPE_TEXT_FLAG_NO_SUGGESTIONS,i==3?80:300);
            fields[i].setText(str(h,keys[i]));
        }
        button(c,tr("حفظ الملاحظات","Save notes"),()->{
            Map<String,String> f=form("saveHealth");f.put("revision",str(data,"revision"));
            for(int i=0;i<4;i++)f.put(keys[i],val(fields[i]));send(f,2);
        });
        button(c,tr("مسح الملاحظات","Clear notes"),()->confirm(tr("مسح الملاحظات الشخصية فقط؟","Clear personal notes only?"),()->{
            Map<String,String> f=form("clearHealth");f.put("revision",str(data,"revision"));send(f,2);
        })).setBackground(paint(INK,14));
        text(body,tr("تقاريري","My reports"),20,INK);JSONArray vs=data.optJSONArray("visits");int count=0;
        for(int i=0;i<vs.length();i++){JSONObject v=at(vs,i);if(!v.optBoolean("report"))continue;
            count++;LinearLayout card=box(body,WHITE);text(card,str(v,"lab")+" · "+str(v,"time"),16,INK);openReport(card,v);}
        if(count==0)text(body,tr("لا توجد تقارير متاحة بعد","No available reports yet"),14,GRAY);
        button(body,tr("تسجيل الخروج","Sign out"),()->{
            stopWatch();here=null;stopGps();data=new JSONObject();reset(-1);busy=true;
            notice.setOnClickListener(null);notice.setText(tr("تسجيل الخروج…","Signing out…"));
            io.execute(()->{
                try{link.submit(form("logout"));}catch(Exception ignored){}finally{link.clear();}
                ui.post(()->{if(!isDestroyed()){busy=false;notice.setText(tr("انتهت الجلسة المحلية","Local session ended"));pairing();}});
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
            if(!manager.isProviderEnabled(provider)){toast(tr("فعّل الموقع أو ابحث باسم المنطقة","Enable location or search by area"));return;}
            notice.setText(tr("جارٍ تحديد الموقع…","Finding your location…"));
            locator=new LocationListener(){
                public void onLocationChanged(Location l){
                    if(locator!=this || !data.has("profile") || page!=0)return;
                    stopGps();here=l;notice.setText(tr("موقع تقريبي · لا يُرفع للخادم","Approximate location · Not uploaded"));if(page==0)labs();
                }
                public void onStatusChanged(String p,int s,Bundle e){}
                public void onProviderEnabled(String p){}
                public void onProviderDisabled(String p){stopGps();}
            };
            LocationListener pending=locator;
            manager.requestSingleUpdate(provider,locator,Looper.getMainLooper());
            ui.postDelayed(()->{if(locator==pending){stopGps();notice.setText(tr("تعذر التقاط الموقع · ابحث بالمنطقة","Location unavailable · Search by area"));}},25000);
        }catch(RuntimeException e){stopGps();toast(tr("الموقع غير متاح","Location unavailable"));}
    }
    void stopGps(){
        if(locator!=null){try{getSystemService(LocationManager.class).removeUpdates(locator);}catch(RuntimeException ignored){}locator=null;}
    }
    void syncPush(){
        if(!data.has("profile") || !getSystemService(NotificationManager.class).areNotificationsEnabled())return;
        final long run=epoch.get();
        Cloud.token(token->{
            if(epoch.get()!=run || !watching || isDestroyed())return;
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
        if(code==5 && data.has("profile") && page==0){
            if(granted(Manifest.permission.ACCESS_FINE_LOCATION)||granted(Manifest.permission.ACCESS_COARSE_LOCATION))locate();
            else toast(tr("تقدر تبحث يدوياً بدون موقع","You can search manually without location"));
        }
        if(code==6)syncPush();
        if(code==6)toast(granted(Manifest.permission.POST_NOTIFICATIONS)?tr("فُعّلت تنبيهات الزيارة","Visit alerts enabled"):tr("تبقى التحديثات داخل التطبيق","Updates remain available in the app"));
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
        notice.setText(tr("تحديث جديد • اضغط لعرض المواعيد","New update • Tap to view appointments"));
        notice.setOnClickListener(v->{if(!busy&&data.has("profile"))request(link::load,1);});
        if(page==1&&!busy)request(link::load,1);
        if(Build.VERSION.SDK_INT>=33&&!granted(Manifest.permission.POST_NOTIFICATIONS))return;
        PendingIntent open=PendingIntent.getActivity(this,0,new Intent(this,MainActivity.class).setAction("iq.li.care.UPDATES"),PendingIntent.FLAG_IMMUTABLE|PendingIntent.FLAG_UPDATE_CURRENT);
        Notification n=new Notification.Builder(this,CHANNEL).setSmallIcon(R.drawable.pulse).setContentTitle("LI Care")
            .setContentText(tr("تحديث جديد داخل التطبيق","New update in the app")).setVisibility(Notification.VISIBILITY_PRIVATE)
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
        if(hiddenSince>0 && SystemClock.elapsedRealtime()-hiddenSince>120000 && (data.has("profile")||busy)){
            stopWatch();data=new JSONObject();here=null;redraw=null;body.removeAllViews();nav.removeAllViews();link.clear();recreate();
        }
        hiddenSince=0;
    }
    @Override protected void onDestroy(){
        stopWatch();io.shutdownNow();events.shutdownNow();ui.removeCallbacksAndMessages(null);super.onDestroy();
    }
}
