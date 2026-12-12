(() => {
    const form=document.querySelector('#checkout-delivery'); if(!form) return;
    const total=document.querySelector('#delivery-total');
    function sync(){
        const method=form.querySelector('input[name="method"]:checked')?.value;
        const courier=method==='courier', meetup=method==='meetup';
        const address=form.elements.address, slot=form.elements.slot_id;
        document.querySelector('#courier-fields').hidden=!courier;
        document.querySelector('#meetup-fields').hidden=!meetup;
        address.disabled=!courier; address.required=courier; slot.disabled=!meetup; slot.required=meetup;
        total.textContent='RM'+((Number(total.dataset.subtotal)+(courier?Number(total.dataset.fee):0))/100).toFixed(2);
    }
    form.querySelectorAll('input[name="method"]').forEach(el=>el.addEventListener('change',sync)); sync();
})();
