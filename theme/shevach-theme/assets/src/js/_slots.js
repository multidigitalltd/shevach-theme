/**
 * Checkout: delivery date and time (core/includes/store/class-slots.php). The date list comes
 * from the server; choosing a date fills the time list with that day's slots (Friday has its
 * own), keeping the chosen time when the new day has it. Without JavaScript the time list
 * shows the slots of the date chosen before, and the server checks the pair either way.
 * With store pickup the legend says "Pickup date and time".
 */
export function initSlots() {
  var box = document.getElementById('shevach-slot');
  if (!box) {
    return;
  }
  var date = box.querySelector('select[name="shevach_slot_date"]');
  var time = box.querySelector('select[name="shevach_slot_time"]');
  if (!date || !time) {
    return;
  }
  var slots = {};
  try {
    slots = JSON.parse(box.getAttribute('data-slots') || '{}') || {};
  } catch (e) {
    slots = {};
  }

  function option(value, text) {
    var o = document.createElement('option');
    o.value = value;
    o.textContent = text;
    return o;
  }

  function fill() {
    var kept = time.value;
    var list = slots[date.value] || [];
    time.textContent = '';
    time.appendChild(option('', box.getAttribute(list.length ? 'data-choose' : 'data-first') || ''));
    list.forEach(function (slot) {
      time.appendChild(option(slot[0], slot[1]));
    });
    // The same time when the new day has it, else the day's first slot (as the plugin did).
    var keep = list.some(function (slot) { return slot[0] === kept; });
    time.value = keep ? kept : (list[0] ? list[0][0] : '');
    time.disabled = !list.length;
  }
  date.addEventListener('change', fill);
  if (!date.value) {
    time.disabled = true;
  }

  // Pickup or delivery (the choice above the address, see _pickup.js).
  var legend = box.querySelector('legend');
  var words = { delivery: legend.textContent, pickup: box.getAttribute('data-legend-pickup') || legend.textContent };
  var mode = (window.shevachSlotField || {}).mode;
  if (mode) {
    // Read from the checked radio, not from one event: _pickup.js also sets the radios itself
    // (a returning shopper, a changed shipping rate) without a change event of their own.
    var sync = function () {
      var checked = document.querySelector('input[name="' + mode + '"]:checked');
      legend.textContent = words[checked && checked.value === 'pickup' ? 'pickup' : 'delivery'];
    };
    sync();
    document.addEventListener('change', function () {
      window.setTimeout(sync, 0); // After _pickup.js has handled the same change.
    });
  }
}
