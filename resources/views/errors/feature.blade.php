@include('errors.layout', [
    'code' => 403,
    'title' => 'Not in your current plan',
    'message' => 'The “'.$label.'” feature isn’t included in your current subscription. An administrator can enable it from Subscription & add-ons, then this page will be available.',
])
