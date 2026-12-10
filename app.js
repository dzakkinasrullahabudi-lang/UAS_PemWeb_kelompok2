document.addEventListener('click',function(ev){const b=ev.target.closest('[data-confirm]');if(b&&!confirm(b.dataset.confirm))ev.preventDefault()});
(() => {
  const form=document.getElementById('sale-form');
  if(!form)return;
  const list=document.getElementById('items'),total=document.getElementById('total'),template=document.getElementById('new-item-options');
  const format=n=>'Rp '+new Intl.NumberFormat('id-ID').format(n);
  function update(){let sum=0;list.querySelectorAll('.sale-row').forEach(row=>{const opt=row.querySelector('select').selectedOptions[0];const qty=Number(row.querySelector('[name="jumlah[]"]').value)||0;sum+=(Number(opt?.dataset.price)||0)*qty});total.textContent=format(sum)}
  document.getElementById('add-row').addEventListener('click',()=>{const row=list.querySelector('.sale-row').cloneNode(true);const select=row.querySelector('select');if(template)select.innerHTML=template.content.querySelector('select').innerHTML;select.selectedIndex=0;const detail=row.querySelector('[name="detail_id[]"]');if(detail)detail.value='';row.querySelector('[name="jumlah[]"]').value=1;list.appendChild(row);update()});
  list.addEventListener('input',update);list.addEventListener('change',update);
  list.addEventListener('click',ev=>{if(ev.target.matches('.remove')){if(list.querySelectorAll('.sale-row').length>1)ev.target.closest('.sale-row').remove();update()}});
  update();
})();
