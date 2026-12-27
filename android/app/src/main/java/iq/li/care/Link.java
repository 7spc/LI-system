package iq.li.care;

import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.util.*;
import org.json.JSONObject;

final class Link {
    private static final String BASE="http://127.0.0.1:8090";
    private final CookieManager jar=new CookieManager(null,CookiePolicy.ACCEPT_ORIGINAL_SERVER);
    private volatile String device="";
    private String csrf="";
    boolean paired(){return !device.isEmpty();}
    void clear(){device="";csrf="";jar.getCookieStore().removeAll();}
    JSONObject pair(String code) throws Exception{
        clear();
        device=exchange("/android/pair",Collections.emptyMap(),code).getString("key");
        return load();
    }
    JSONObject load() throws Exception{
        JSONObject data=exchange("/patient",null,null);
        csrf=data.getString("csrf");
        return data;
    }
    JSONObject submit(Map<String,String> fields) throws Exception{
        fields.put("_token",csrf);
        return exchange("/patient",fields,null);
    }
    boolean register(String token) throws Exception{
        return exchange("/android/push",Collections.emptyMap(),token).getBoolean("enabled");
    }
    int watch(int version) throws Exception{
        return exchange("/android/watch",null,String.valueOf(version)).getInt("version");
    }
    private JSONObject exchange(String path,Map<String,String> fields,String extra) throws Exception{
        URL endpoint=new URL(BASE+path);
        HttpURLConnection c=(HttpURLConnection)endpoint.openConnection(Proxy.NO_PROXY);
        boolean portal=path.equals("/patient");
        try{
            c.setConnectTimeout(5000);c.setReadTimeout(30000);c.setInstanceFollowRedirects(false);c.setUseCaches(false);
            if(paired()) c.setRequestProperty("X-LI-Device",device);
            if(extra!=null)c.setRequestProperty(fields==null?"X-Version":path.endsWith("push")?"X-Push":"X-Pair",extra);
            if(portal){
                c.setRequestProperty("Accept","application/vnd.li.android+json");
                for(Map.Entry<String,List<String>> entry:jar.get(endpoint.toURI(),Collections.emptyMap()).entrySet())
                    if(!entry.getValue().isEmpty())c.setRequestProperty(entry.getKey(),String.join("; ",entry.getValue()));
            }
            if(fields!=null){
                StringJoiner encoded=new StringJoiner("&");
                for(Map.Entry<String,String> e:fields.entrySet())encoded.add(URLEncoder.encode(e.getKey(),"UTF-8")+"="+URLEncoder.encode(e.getValue(),"UTF-8"));
                byte[] bytes=encoded.toString().getBytes(StandardCharsets.UTF_8);
                c.setRequestMethod("POST");c.setRequestProperty("Origin",BASE);
                c.setRequestProperty("Content-Type","application/x-www-form-urlencoded");
                c.setDoOutput(true);c.setFixedLengthStreamingMode(bytes.length);
                try(OutputStream out=c.getOutputStream()){out.write(bytes);}
            }
            int status=c.getResponseCode();
            if(portal)jar.put(endpoint.toURI(),c.getHeaderFields());
            if(status==303&&portal&&fields!=null){c.disconnect();return load();}
            // Never replay a write or present an expired submission as successful.
            if(status==419&&portal)throw new SecurityException();
            if(status==403)throw new SecurityException();
            if(status!=200)throw new IOException();
            try(InputStream in=c.getInputStream();ByteArrayOutputStream out=new ByteArrayOutputStream()){
                byte[] buf=new byte[8192];int n;
                while((n=in.read(buf))!=-1){out.write(buf,0,n);if(out.size()>4194304)throw new IOException();}
                return new JSONObject(out.toString("UTF-8"));
            }
        }finally{c.disconnect();}
    }
}
