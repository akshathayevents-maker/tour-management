<div class="plan-edit" data-plan-row>
    <label class="bk-label">What for
        <input name="instalments[{{ $i }}][label]" value="{{ $row[0] }}" maxlength="60" placeholder="e.g. Advance" class="bk-input">
    </label>
    <label class="bk-label">Amount
        <input name="instalments[{{ $i }}][amount]" value="{{ $row[1] }}" type="number" inputmode="decimal" min="0.01" step="0.01" class="bk-input" data-plan-amount>
    </label>
    <label class="bk-label">Due on
        <input name="instalments[{{ $i }}][due_on]" value="{{ $row[2] }}" type="date" class="bk-input">
    </label>
    <button type="button" class="bk-text-btn is-danger" data-plan-remove hidden>Remove</button>
</div>
