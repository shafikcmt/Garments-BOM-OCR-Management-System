{{--
    Saves the Adj. Qty boxes of the items table below it. The boxes are not
    form fields: the script packs only the changed ones into one JSON field,
    since a Final Requisition has more lines than PHP takes as single fields.
--}}
@php($reasonNeeded = ! $requisition->isEditable())
<form method="POST" action="{{ route('store.stock.requisitions.adjustments', $requisition) }}" id="adjustForm" class="gx-adj-bar">
    @csrf
    <input type="hidden" name="adjustments_json" value="">
    <div class="small gx-adj-help">
        <strong>Adj. Qty</strong>: type a quantity to buy more or less than calculated. The Amount follows, and the extra months become Adj. Qty x the number of months. Clear the box to go back to the calculated Qty.
        <div class="text-danger" role="alert">{{ $errors->first('adjustments') ?: ($errors->first('adjustments.*') ?: $errors->first('adjustment_reason')) }}</div>
    </div>
    <input type="text" name="adjustment_reason" class="form-control form-control-sm" maxlength="1000" value="{{ old('adjustment_reason') }}"
           placeholder="{{ $reasonNeeded ? 'Reason for the change' : 'Reason (optional)' }}" aria-label="Reason for the change" @required($reasonNeeded)>
    <button type="submit" class="btn btn-sm btn-primary" disabled><i class="bi bi-save me-1" aria-hidden="true"></i><span>Save Adj. Qty</span></button>
</form>
<style>
    .gx-adj-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-bottom: 1rem; }
    .gx-adj-bar .gx-adj-help { flex: 1 1 320px; }
    .gx-adj-bar input[type="text"] { flex: 0 1 260px; }
    .gx-adj-bar .btn { white-space: nowrap; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var card = document.getElementById('gxItemsCard'), form = document.getElementById('adjustForm');
    var boxes = Array.prototype.slice.call(card.querySelectorAll('.js-adj'));
    var button = form.querySelector('button'), sending = false;
    var money = function (v) { return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    // An empty box stands for the calculated quantity.
    var valueOf = function (box) { return box.value === '' ? box.dataset.calculated : box.value; };
    var changed = function () { return boxes.filter(function (b) { return valueOf(b) !== b.dataset.saved; }); };
    var amounts = {};

    // The figures as printed, for the lines without a box (not approved).
    card.querySelectorAll('tr[data-gx-row]').forEach(function (row, i) {
        row.dataset.adjRow = i;
        row.querySelectorAll('[data-adj-amount]').forEach(function (cell) {
            amounts[i + ':' + cell.dataset.adjAmount] = parseFloat(cell.textContent.replace(/,/g, '')) || 0;
        });
    });

    function showRow(box) {
        var row = box.closest('tr'), value = valueOf(box), adjusted = value !== box.dataset.calculated;
        var set = function (months, qty, rate) {
            var amount = (parseFloat(qty) || 0) * parseFloat(rate);
            amounts[row.dataset.adjRow + ':' + months] = amount;
            row.querySelector('[data-adj-amount="' + months + '"]').textContent = qty === '' ? '—' : money(amount);
        };
        set('1', value, box.dataset.rate);
        // The server's rule (PlanningQty): an adjusted item is Adj. Qty x months, else last month's consumption.
        row.querySelectorAll('[data-adj-plan]').forEach(function (cell) {
            var months = cell.dataset.adjPlan;
            var qty = adjusted ? String(parseInt(value, 10) * parseInt(months, 10)) : cell.dataset.formula;
            cell.textContent = qty === '' ? '—' : parseFloat(qty).toLocaleString('en-US');
            set(months, qty, row.querySelector('[data-adj-amount="' + months + '"]').dataset.rate);
        });
        box.closest('td').classList.toggle('is-adjusted', adjusted);
    }

    function showTotals() {
        var totals = {}, group = {}, groupQty = 0;
        card.querySelectorAll('tbody tr').forEach(function (row) {
            if (row.dataset.adjRow !== undefined) {
                row.querySelectorAll('[data-adj-amount]').forEach(function (cell) {
                    var m = cell.dataset.adjAmount, v = amounts[row.dataset.adjRow + ':' + m];
                    totals[m] = (totals[m] || 0) + v;
                    group[m] = (group[m] || 0) + v;
                });
                var box = row.querySelector('.js-adj');
                groupQty += box ? (parseFloat(valueOf(box)) || 0) : 0;
                return;
            }
            row.querySelectorAll('[data-adj-sum]').forEach(function (cell) { cell.textContent = money(group[cell.dataset.adjSum] || 0); });
            row.querySelectorAll('[data-adj-sum-qty]').forEach(function (cell) { cell.textContent = groupQty.toLocaleString('en-US'); });
            group = {}; groupQty = 0;
        });
        card.querySelectorAll('[data-adj-total]').forEach(function (cell) { cell.textContent = money(totals[cell.dataset.adjTotal] || 0); });

        var count = changed().length;
        button.disabled = count === 0;
        button.querySelector('span').textContent = count === 0 ? 'Save Adj. Qty' : 'Save Adj. Qty (' + count + ' changed)';
    }

    boxes.forEach(function (box) {
        box.addEventListener('input', function () {
            box.value = box.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
            showRow(box);
            showTotals();
        });
        box.addEventListener('change', function () { box.value = valueOf(box); });
        box.addEventListener('focus', function () { box.select(); });
        box.addEventListener('keydown', function (event) {
            // Enter goes down the same column, as in a spreadsheet.
            if (event.key !== 'Enter') { return; }
            event.preventDefault();
            var column = boxes.filter(function (b) { return ! b.closest('tr').hidden; });
            var next = column[column.indexOf(box) + 1];
            if (next) { next.focus(); }
        });
    });

    form.addEventListener('submit', function () {
        var lines = {};
        changed().forEach(function (box) { lines[box.dataset.line] = valueOf(box); });
        form.elements.adjustments_json.value = JSON.stringify(lines);
        sending = true;
    });

    window.addEventListener('beforeunload', function (event) {
        if (! sending && changed().length) { event.preventDefault(); event.returnValue = ''; }
    });
});
</script>
