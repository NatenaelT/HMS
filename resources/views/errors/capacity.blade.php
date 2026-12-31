@include('errors.layout', [
    'code' => 403,
    'title' => 'Plan limit reached',
    'message' => 'You’ve reached your plan’s limit for “'.$label.'”. An administrator can raise it by upgrading the plan or adding capacity from Subscription & add-ons.',
])
