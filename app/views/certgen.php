<h2 class="sec"><?= e($label) ?></h2>
<iframe id="cf" src="<?= e($frame) ?>" title="<?= e($label) ?>" style="width:100%;border:0;min-height:900px;background:#fff;border-radius:8px"></iframe>
<script>
var f=document.getElementById('cf');
function fit(){try{var d=f.contentDocument;f.style.height=(Math.max(d.body.scrollHeight,d.documentElement.scrollHeight)+20)+'px';}catch(e){}}
f.addEventListener('load',function(){fit();setInterval(fit,700);});
</script>
