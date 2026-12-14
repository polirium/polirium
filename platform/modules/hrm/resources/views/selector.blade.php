<label class="col-md-3">Nhân viên<select class="form-select" name="staff_id" required>
<option value="">Chọn nhân viên</option>
@foreach($active as $s)<option value="{{ $s->id }}">{{ $s->code }} · {{ $s->name }}</option>@endforeach
</select></label>
