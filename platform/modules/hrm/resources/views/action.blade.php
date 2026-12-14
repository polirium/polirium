<form method="post" class="hr-actions mb-3" action="{{ route('hrm.save') }}">
    @include('modules/hrm::context')
    <label><input type="checkbox" name="confirm" required> Đã kiểm tra kỳ {{ $ym }}</label>
    <button class="btn {{ in_array($action,['reject','unlock','cancel_payment'])?'btn-outline-danger':'btn-primary' }}" name="action" value="{{ $action }}">{{ $actions[$action] }}</button>
</form>
