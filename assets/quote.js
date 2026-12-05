(()=>{
const form=document.querySelector('#quoteform'),status=document.querySelector('#status'),button=form.querySelector('button[type=submit]'),captcha=document.querySelector('#quote-captcha');
let config=null,widget=null,busy=false;
function show(state,message){status.dataset.state=state;status.textContent=message;}
function ready(){button.disabled=busy||!config||widget===null||!window.grecaptcha||!grecaptcha.getResponse(widget);}
form.addEventListener('submit',async e=>{
 e.preventDefault();ready();if(button.disabled||!form.reportValidity())return;
 busy=true;ready();button.textContent='Submitting…';show('loading','Submitting your request…');
 try{
 const body=new FormData(form);body.append('csrf',config.csrf);body.append('captcha_token',grecaptcha.getResponse(widget));
 const r=await fetch('api/quote.php',{method:'POST',body,credentials:'same-origin',cache:'no-store'});const data=await r.json();
 if(!r.ok||!data.ok)throw Error(data.message||'Unable to submit. Please try again.');
 form.reset();show('success','Thank you! Your request has been received. Reference: '+data.reference);
 const dialog=document.querySelector('#quote-success-dialog');
 if(dialog&&typeof dialog.showModal==='function'){document.querySelector('#quote-success-reference').textContent=data.reference;try{dialog.showModal();}catch{ /* Inline success remains available. */ }}
 }catch(err){show('error',err.message||'Unable to submit. Please retry.');}
 finally{busy=false;button.textContent='Request a quote →';grecaptcha.reset(widget);ready();}
});
(async()=>{
 try{
 const r=await fetch('api/quote.php',{credentials:'same-origin',cache:'no-store'});
 if(!r.ok)throw Error('Online enquiry service is temporarily unavailable.');
 const data=await r.json();
 if(!data.enabled)throw Error('Online enquiries are not currently enabled.');
 if(!data.site_key||!data.csrf)throw Error('Online verification is unavailable.');
 config=data;
 window.wmgQuoteCaptchaReady=()=>{
 try{captcha.hidden=false;widget=grecaptcha.render('quote-captcha',{sitekey:config.site_key,callback:()=>{ready();if(status.dataset.state!=='success')show('ready','Ready to submit your enquiry.');},'expired-callback':()=>{ready();show('error','Verification expired. Please verify again.');},'error-callback':()=>{ready();show('error','Verification failed. Please try again.');}});show('ready','Complete the verification to submit your request.');ready();}
 catch{captcha.hidden=true;show('error','Verification could not load. Please refresh or contact us directly.');}
 };
 const s=document.createElement('script');s.src='https://www.google.com/recaptcha/api.js?onload=wmgQuoteCaptchaReady&render=explicit';s.async=true;s.onerror=()=>show('error','Verification unavailable. Please refresh or contact us directly.');document.head.append(s);
 }catch(err){show('error',(err.message||'Online enquiries are unavailable.')+' Please call +92 333 9366834 or email info@wemoveglobal.com.pk.');}
})();
})();