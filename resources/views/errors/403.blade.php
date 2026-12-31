@include('errors.layout', [
    'code' => 403,
    'title' => 'Access denied',
    'message' => $exception?->getMessage() ?: "You don't have permission to view this page. If you think this is a mistake, contact your administrator.",
])
