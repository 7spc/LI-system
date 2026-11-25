const {chromium}=require('playwright');
const {readFileSync}=require('fs');const {execFileSync}=require('child_process');
(async()=>{
 const seed=JSON.parse(readFileSync(process.env.BROWSER_SEED_PATH,'utf8'));
 const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
 const noJs=await browser.newContext({javaScriptEnabled:false});
 const noJsPage=await noJs.newPage();
 for(const path of ['/identity','/invitation','/reset-password']){
  await noJsPage.goto('http://127.0.0.1:58080'+path);
  if(await noJsPage.locator('form button:not([disabled])').count())throw Error('Unsafe no-JS form at '+path);
  if(await noJsPage.locator('form:not([method="post"])').count())throw Error('Non-POST form at '+path);
 }
 await noJs.close();
 const page=await browser.newPage({viewport:{width:375,height:812}});
 const errors=[];page.on('pageerror',error=>errors.push(error.message));
 const landingResponse=await page.goto('http://127.0.0.1:58080/');
 if(!landingResponse || !landingResponse.ok())throw Error('Public landing unavailable');
 const stylesheet=await page.request.get('http://127.0.0.1:58080/landing/styles.css');
 if(!stylesheet.ok() || !(stylesheet.headers()['content-type'] || '').includes('text/css'))throw Error('Landing stylesheet unavailable');
 if(await page.locator('form,input,a[href*="/platform/"],a[href="/identity"]').count())throw Error('Public landing exposes account boundary');
 if(await page.locator('button:disabled').count()!==2)throw Error('Public account actions must remain disabled');
 for(const width of [320,375,768,1440]) {await page.setViewportSize({width,height:900});if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Landing horizontal overflow at '+width);}
 await page.setViewportSize({width:375,height:812});
 await page.goto('http://127.0.0.1:58080/invitation#'+new URLSearchParams(seed));
 await page.locator('#invite-email').fill(seed.email);await page.locator('#invite-password').fill('Synthetic!Password123');await page.locator('#invite-confirm').fill('Synthetic!Password123');
 await page.locator('#invite button').click();await page.locator('#login-email').waitFor({state:'visible'});
 await page.locator('#login-email').fill(seed.email);await page.locator('#login-password').fill('Synthetic!Password123');await page.locator('#login button').click();
 await page.locator('#enroll-password').waitFor({state:'visible'});await page.locator('#enroll-password').fill('Synthetic!Password123');await page.locator('#enroll button').click();await page.locator('#mfa-secret').waitFor({state:'visible'});
 const secret=await page.locator('#mfa-secret').textContent();
 const otp=execFileSync(process.env.PHP_BINARY || 'php',['-r',"require 'vendor/autoload.php'; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(trim(stream_get_contents(STDIN)));"],{input:secret,cwd:process.cwd(),encoding:'utf8'}).trim();
 await page.locator('#confirm-code').fill(otp);await page.locator('#confirm button').click();await page.locator('#account').waitFor({state:'visible'});
 const codes=await page.locator('#recovery-codes').textContent();if(codes.split('\n').length!==8)throw Error('Recovery code presentation failed');
 await page.locator('#clear-recovery').click();await page.locator('#accept-button').click();await page.waitForFunction(()=>document.getElementById('notice').textContent.includes('تم تفعيل عضويتك'));
 for(const width of [320,375,768,1440]) {await page.setViewportSize({width,height:900});if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('Horizontal overflow at '+width);}
 await page.locator('#logout button').click();await page.waitForURL('**/identity');
 await page.setViewportSize({width:375,height:812});if (process.env.BROWSER_SCREENSHOT_PATH) await page.screenshot({path:process.env.BROWSER_SCREENSHOT_PATH,fullPage:true});
 if(errors.length)throw Error(errors.join('\n'));console.log('PASS: browser invitation registration, login, MFA enrollment, recovery display, acceptance, logout; no overflow at 320/375/768/1440; no page errors.');await browser.close();
})().catch(error=>{console.error(error);process.exit(1)});
