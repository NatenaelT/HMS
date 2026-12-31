@include('errors.layout', [
    'code' => 500,
    'title' => 'Server error',
    'message' => 'Something went wrong on our end. Our team has been notified. Please try again in a few moments.',
])
