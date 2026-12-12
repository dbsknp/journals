<?php
$__labels = apc_method_labels(); $__editable = apc_amount_editable();
$__prices = []; foreach ($methods as $__m) { [$__a, $__c] = apc_price($__m); $__prices[$__m] = ['amount' => $__a, 'currency' => $__c, 'label' => $__a > 0 ? apc_money($__a, $__c) : $__c]; }
$__cfg = ['api' => apc_sub_url('api'), 'csrf' => csrf_token(), 'site' => setting('journal_name'), 'prices' => $__prices, 'editable' => $__editable,
    'paypalClient' => in_array('paypal', $methods, true) ? trim(setting('apc_paypal_client_id')) : '', 'paypalCur' => $__prices['paypal']['currency'] ?? 'USD'];
$__intro = trim(setting('apc_intro'));
?>
<h1>Article Processing Charge (APC) Payment</h1>
<div class="card highlight"><div class="prose"><?= $__intro !== '' ? clean_html($__intro) : '<p>Authors of accepted manuscripts can pay the Article Processing Charge (APC) here. Enter your manuscript details, choose a payment method and complete the payment. You will receive a confirmation email, and the editorial office is notified automatically.</p>' ?></div></div>
<?php if (!$methods): ?><div class="alert alert-danger">Online APC payment is not available at the moment. Please contact the editorial office.</div><?php else: ?>
<section class="card" id="pay"><h2>Payment details</h2>
<div id="apcMsg" class="alert" style="display:none" role="alert"></div>
<form id="apcForm" class="cform sform" novalidate onsubmit="return false" autocomplete="on">
<div class="sf-grid">
<div class="sf-f"><label for="apc-ms">Manuscript / Article ID</label><input type="text" id="apc-ms" name="manuscript_id" value="<?= e($prefMs) ?>" required maxlength="60" placeholder="e.g. SUB-2026-0001 or IJSSSR-0818"></div>
<div class="sf-f"><label for="apc-email">Email address <span class="hint">(confirmation is sent here)</span></label><input type="email" id="apc-email" name="author_email" required maxlength="190" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false"></div>
<div class="sf-f sf-full"><label for="apc-title">Article title</label><input type="text" id="apc-title" name="article_title" required maxlength="500"></div>
<div class="sf-f"><label for="apc-name">Author name</label><input type="text" id="apc-name" name="author_name" required maxlength="150" autocomplete="name"></div>
<?php if ($__editable): ?><div class="sf-f"><label for="apc-amount">APC amount <span class="hint" id="apcCur"></span></label><input type="text" id="apc-amount" name="amount" inputmode="decimal" required maxlength="10" placeholder="Amount"></div><?php endif; ?>
</div>
<div class="hp" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<h3>Choose a payment method</h3>
<div class="apc-methods" role="radiogroup">
<?php foreach ($methods as $__i => $__m): ?><label class="apc-method"><input type="radio" name="method" value="<?= e($__m) ?>"<?= $__i === 0 ? ' checked' : '' ?>><span><strong><?= e($__labels[$__m]) ?></strong><small><?= $__editable ? e($__prices[$__m]['currency']) : e($__prices[$__m]['label']) ?></small></span></label><?php endforeach; ?>
</div>
<p class="apc-amt" id="apcAmt"></p>

<?php if (in_array('paypal', $methods, true)): ?><div class="apc-panel" data-panel="paypal"><p>Pay securely with PayPal. You will return to this website after the payment.</p><div id="paypalBox"></div></div><?php endif; ?>
<?php if (in_array('razorpay', $methods, true)): ?><div class="apc-panel" data-panel="razorpay" hidden><p>Pay with UPI, debit card, credit card, net banking and other methods enabled by Razorpay. A secure Razorpay window opens, and you return to this website after the payment.</p><button class="btn" type="button" id="rzpBtn">Pay with Razorpay</button></div><?php endif; ?>
<?php if (in_array('upi', $methods, true)): ?><div class="apc-panel" data-panel="upi" hidden>
<p>Pay directly from any UPI app. Your payment will be marked <strong>verified</strong> after the editorial office checks it, so please submit the UTR / reference number after paying.</p>
<button class="btn" type="button" id="upiBtn">Show UPI ID, QR code and payment link</button>
<div id="upiBox" hidden>
<div class="apc-upi"><div class="apc-qr"><img id="upiQr" alt="UPI QR code" width="260" height="260"></div>
<div><dl class="apc-dl"><dt>UPI ID</dt><dd id="upiId"></dd><dt>Payee</dt><dd id="upiPayee"></dd><dt>Amount</dt><dd id="upiAmount"></dd><dt>Reference (note)</dt><dd id="upiRef"></dd></dl>
<p><a class="btn btn-accent" id="upiLink" href="#">Open in UPI app</a></p><p class="small muted">On a phone, the button opens your UPI app. On a computer, scan the QR code with any UPI app.</p></div></div>
<div class="sf-f" style="margin-top:14px"><label for="upiUtr">After paying, enter the UTR / transaction reference number</label><input type="text" id="upiUtr" maxlength="30" autocomplete="off" placeholder="e.g. 412345678901"></div>
<p><button class="btn" type="button" id="upiSubmit">Submit payment reference</button></p></div></div><?php endif; ?>
</form>
<p class="small muted">Card details are never stored on this website; payments are processed by PayPal / Razorpay / your UPI app. Already paid? <a href="<?= e(apc_sub_url('status')) ?>">Check payment status</a>.</p>
</section>
<script>window.APC_CFG=<?= json_encode($__cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script>
(function(){
var C=window.APC_CFG,F=document.getElementById('apcForm'),M=document.getElementById('apcMsg');
function say(t,ok){M.className='alert '+(ok?'alert-success':'alert-danger');M.textContent=t;M.style.display='block';M.scrollIntoView({block:'center'});}
function method(){var r=F.querySelector('input[name=method]:checked');return r?r.value:''}
function body(op,extra){var fd=new FormData(F);fd.append('_csrf',C.csrf);fd.append('op',op);for(var k in extra){fd.append(k,extra[k])}return fd}
function post(op,extra){return fetch(C.api,{method:'POST',body:body(op,extra||{}),credentials:'same-origin'}).then(function(r){return r.json().catch(function(){return{ok:false,error:'Unexpected server response.'}})})}
function valid(){var f=F.querySelectorAll('input[required]'),i;for(i=0;i<f.length;i++){if(!f[i].checkValidity()){f[i].reportValidity();return false}}return true}
function load(src,cb){var s=document.createElement('script');s.src=src;s.async=true;s.onload=cb;s.onerror=function(){say('Could not load the payment service. Please check your connection and try again.')};document.head.appendChild(s)}
function panels(){var m=method(),p=F.querySelectorAll('.apc-panel'),i,pr=C.prices[m]||{};
for(i=0;i<p.length;i++){p[i].hidden=(p[i].getAttribute('data-panel')!==m)}
var a=document.getElementById('apcAmt');if(a){a.textContent=C.editable?'Currency: '+(pr.currency||''):'Amount payable: '+(pr.label||'')}
var c=document.getElementById('apcCur');if(c){c.textContent='('+(pr.currency||'')+')'}
if(m==='paypal'){initPaypal()}if(m==='razorpay'){initRzp()}}
var ppDone=false;
function initPaypal(){if(ppDone||!C.paypalClient)return;ppDone=true;
load('https://www.paypal.com/sdk/js?client-id='+encodeURIComponent(C.paypalClient)+'&currency='+encodeURIComponent(C.paypalCur)+'&intent=capture&components=buttons',function(){
var tok='';
paypal.Buttons({style:{layout:'vertical',shape:'rect'},
onClick:function(d,a){return valid()?a.resolve():a.reject()},
createOrder:function(){return post('paypal_create').then(function(j){if(!j.ok){say(j.error||'Could not start the payment.');throw new Error(j.error)}tok=j.token;return j.orderID})},
onApprove:function(d){return post('paypal_capture',{orderID:d.orderID,token:tok}).then(function(j){if(j.ok){location.href=j.redirect}else{say(j.error||'The payment could not be confirmed.')}})},
onError:function(){say('PayPal could not complete the payment. No payment was recorded. Please try again.')}
}).render('#paypalBox')})}
var rzDone=false;
function initRzp(){if(rzDone)return;rzDone=true;load('https://checkout.razorpay.com/v1/checkout.js',function(){})}
var rb=document.getElementById('rzpBtn');
if(rb){rb.addEventListener('click',function(){if(!valid())return;rb.disabled=true;
post('rzp_create').then(function(j){rb.disabled=false;
if(!j.ok){say(j.error||'Could not start the payment.');return}
if(typeof Razorpay==='undefined'){say('The Razorpay window could not be loaded. Please reload the page.');return}
var o=new Razorpay({key:j.key,amount:j.amount,currency:j.currency,name:j.name,description:j.desc,order_id:j.order_id,prefill:{name:j.prefill_name,email:j.prefill_email},
callback_url:j.callback,redirect:true,theme:{color:'#14365d'},modal:{ondismiss:function(){say('The payment window was closed. No payment was made.')}}});
o.open()}).catch(function(){rb.disabled=false;say('Network error. Please try again.')})})}
var ub=document.getElementById('upiBtn'),ref='',tk='',redir='';
if(ub){ub.addEventListener('click',function(){if(!valid())return;ub.disabled=true;
post('upi_start').then(function(j){ub.disabled=false;
if(!j.ok){say(j.error||'Could not prepare the UPI payment.');return}
ref=j.ref;tk=j.token;redir=j.redirect;
document.getElementById('upiQr').src=j.qr;document.getElementById('upiId').textContent=j.upi_id;document.getElementById('upiPayee').textContent=j.payee;
document.getElementById('upiAmount').textContent=j.amount;document.getElementById('upiRef').textContent=j.ref;document.getElementById('upiLink').href=j.link;
document.getElementById('upiBox').hidden=false;if(j.utr){location.href=redir}}).catch(function(){ub.disabled=false;say('Network error. Please try again.')})})}
var us=document.getElementById('upiSubmit');
if(us){us.addEventListener('click',function(){var u=document.getElementById('upiUtr').value;us.disabled=true;
post('upi_utr',{ref:ref,token:tk,utr:u}).then(function(j){us.disabled=false;if(j.ok){location.href=j.redirect}else{say(j.error||'Could not save the reference.')}}).catch(function(){us.disabled=false;say('Network error. Please try again.')})})}
var rs=F.querySelectorAll('input[name=method]'),i;for(i=0;i<rs.length;i++){rs[i].addEventListener('change',panels)}
panels();
})();
</script>
<?php endif; ?>
