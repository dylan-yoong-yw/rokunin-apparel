// Update the server-side cart and redraw only the cart section, not the page.
(() => {
    const root = document.querySelector('#cart-module');
    if (!root) return;
    const items = document.querySelector('#cart-items');
    const message = document.querySelector('#cart-message');
    const money = cents => 'RM' + (cents / 100).toFixed(2);
    const node = (tag, text, cls) => { const el = document.createElement(tag); if (text !== undefined) el.textContent = text; if (cls) el.className = cls; return el; };
    const actionButton = (text, value, cls) => { const b = node('button', text, 'btn '+cls); b.name='action'; b.value=value; b.type='submit'; if(value==='remove') b.formNoValidate=true; return b; };
    function draw(cart) {
        items.replaceChildren();
        if (!cart.items.length) items.append(node('p','Your cart is empty. Continue shopping to add jerseys.'));
        for (const item of cart.items) {
            const row=node('article',undefined,'cart-item'), info=node('div');
            info.append(node('h3',item.name),node('p',`Size ${item.size} · ${money(item.base)} base + ${money(item.surcharge)} surcharge`),node('strong',money(item.line)));
            const form=node('form',undefined,'cart-actions'); form.method='post';
            const key=node('input'); key.type='hidden'; key.name='key'; key.value=item.key;
            const label=node('label','Quantity '), qty=node('input'); qty.type='number'; qty.name='qty'; qty.min=1; qty.max=20; qty.required=true; qty.value=item.qty; label.append(qty);
            form.append(key,label,actionButton('Update','update','btn-secondary'),actionButton('Remove','remove','btn-danger')); row.append(info,form); items.append(row);
        }
        if(cart.unavailable) { const form=node('form',undefined,'cart-actions'); form.method='post'; form.append(node('p','Some products are no longer available.'),actionButton('Remove unavailable items','clear_unavailable','btn-secondary')); items.append(form); }
        for (const [id,value] of [['cart-base',cart.base],['cart-surcharge',cart.surcharge],['cart-total',cart.subtotal]]) document.getElementById(id).textContent=money(value);
        document.getElementById('cart-badge').textContent=cart.count;
        document.getElementById('cart-checkout').hidden=!cart.items.length||cart.unavailable;
    }
    let busy=false;
    async function update(form,action) {
        if(busy) return; if(action==='update'&&!form.reportValidity()) return;
        const body=Object.fromEntries(new FormData(form)); body.action=action;
        busy=true; root.setAttribute('aria-busy','true');
        root.querySelectorAll('button,input').forEach(el=>el.disabled=true);
        try { const data=await apiRequest('api/cart.php',body); if(!data.ok) throw new Error(data.error); draw(data.cart); message.textContent='Cart updated.'; message.className='alert alert-success'; }
        catch(error) { message.textContent=error.message||'Could not update the cart.'; message.className='alert alert-error'; }
        finally { busy=false; root.removeAttribute('aria-busy'); root.querySelectorAll('button,input').forEach(el=>el.disabled=false); }
    }
    items.addEventListener('submit',event=>{event.preventDefault(); update(event.target,event.submitter?.value||'update');});
})();
