@include('errors.layout', [
    'code' => 401,
    'title' => 'Not authenticated',
    'message' => 'You need to sign in to continue.',
])
