<tr>
    <td><input type="number" min="1" max="99" name="people[{{ $i }}][from_line]" value="{{ $r['from_line'] ?? '' }}" class="form-control form-control-sm" aria-label="From line"></td>
    <td><input type="number" min="1" max="99" name="people[{{ $i }}][to_line]" value="{{ $r['to_line'] ?? '' }}" class="form-control form-control-sm" aria-label="To line"></td>
    <td><input type="text" maxlength="60" name="people[{{ $i }}][pm_name]" value="{{ $r['pm_name'] ?? '' }}" class="form-control form-control-sm" aria-label="PM name"></td>
    <td><input type="text" maxlength="60" name="people[{{ $i }}][head_name]" value="{{ $r['head_name'] ?? '' }}" class="form-control form-control-sm" aria-label="Head name"></td>
    <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm p-remove"><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove</button></td>
</tr>
