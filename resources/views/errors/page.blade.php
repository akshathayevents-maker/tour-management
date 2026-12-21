{{--
    Every error page. It needs no database, session or built files, because any
    of them may be the thing that is broken.
--}}
@php
    $code = $exception->getStatusCode();

    // A customer who opened a shared link has no account here: no sign-in button for them.
    $shared = request()->is('q/*', 't/*', 'v/*');

    [$heading, $text] = match (true) {
        $code === 404 && $shared => ['This link does not work', 'It may have been turned off or copied without its last letters. Please ask your travel company for a new link.'],
        $code === 404 => ['We could not find this page', 'The address may be wrong or old, or the record may have been removed.'],
        $code === 403 => ['You cannot open this', 'Your account does not have access to this page. Ask your company admin if you need it.'],
        $code === 419 => ['This page was open too long', 'Nothing was saved. Go back, refresh the page and send it again.'],
        $code === 422 => ['This could not be done', $exception->getMessage() ?: 'Something changed since you opened the page. Go back, refresh it and try again.'],
        $code === 429 => ['Too many tries', 'Please wait a minute, then try again.'],
        $code === 503 => ['We are updating the app', 'This takes a few minutes. Please try again soon.'],
        $code >= 500 => ['Something went wrong on our side', 'Your last change may not be saved. Please try again in a minute.'],
        default => ['This page cannot be opened this way', 'Go back and use the buttons on the page.'],
    };

    $previous = url()->previous('');
    $back = $previous !== '' && $previous !== url()->current() && parse_url($previous, PHP_URL_HOST) === request()->getHost() ? $previous : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $heading }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #faf6ef; color: #172342; font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif; line-height: 1.5; }
        main { width: 100%; max-width: 460px; padding: 36px 32px; background: #fff; border: 1px solid #ece4d6; border-radius: 16px; }
        h1 { margin: 0; font-size: 24px; line-height: 1.25; letter-spacing: -.01em; text-wrap: balance; }
        p { margin: 10px 0 0; font-size: 15px; color: #4b5563; overflow-wrap: anywhere; }
        nav { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
        a { padding: 11px 18px; border: 1.5px solid #d9d2c3; border-radius: 10px; color: #172342; font-size: 14px; font-weight: 600; text-decoration: none; }
        a:first-child { background: #172342; border-color: #172342; color: #fff; }
        a:focus-visible { outline: 2px solid #D98262; outline-offset: 2px; }
        small { display: block; margin-top: 24px; font-size: 12px; color: #6b7280; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $heading }}</h1>
        <p>{{ $text }}</p>
        @if ($back || ! $shared)
            <nav>
                @if ($back) <a href="{{ $back }}">Go back</a> @endif
                @unless ($shared) <a href="{{ url('/') }}">Go to the start page</a> @endunless
            </nav>
        @endif
        <small>Error {{ $code }}</small>
    </main>
</body>
</html>
