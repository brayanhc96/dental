@php
    $detail = 'No tienes permiso para ver esta página.';
    if (isset($exception)) {
        $msg = trim((string) $exception->getMessage());
        if ($msg !== '' && $msg !== 'This action is unauthorized.') {
            $detail = $msg;
        }
    }
@endphp
@include('errors.layout', ['code' => 403, 'title' => 'Sin permiso', 'message' => $detail])
