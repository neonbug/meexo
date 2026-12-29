<?php
$titles = [];
if (isSet(View::getSections()['title']))
{
	if (is_array(View::getSections()['title']))
	{
		$titles = array_merge($titles, View::getSections()['title']);
	}
	else
	{
		$titles[] = View::getSections()['title'];
	}
}

if (sizeof($titles) == 0)
{
	$page_title = trans('site::frontend.main.title');
}
else
{
	$page_title = implode(' - ', array_reverse($titles)) . ' | ' . trans('site::frontend.main.title');
}
?>
<html lang="{{ $language->locale }}">
<head>
	<title>{{ $page_title }}</title>
	<meta name="viewport" content="width=device-width, height=device-height, initial-scale=1.0, maximum-scale=1.0" />
	<meta name="description" content="{{ e($__env->yieldContent('description', trans('site::frontend.meta-description'))) }}" />
	<meta name="csrf_token" content="{{ csrf_token() }}" />
	
	<link href='//fonts.googleapis.com/css?family=Lato:100' rel='stylesheet' type='text/css'>

	<style>
		body {
			margin: 0;
			padding: 0;
			width: 100%;
			height: 100%;
			color: #B0BEC5;
			display: table;
			font-weight: 100;
			font-family: 'Lato';
		}

		.container {
			text-align: center;
			display: table-cell;
			vertical-align: middle;
		}

		.content {
			text-align: center;
			display: inline-block;
		}

		.title {
			font-size: 96px;
			margin-bottom: 40px;
		}

		.quote {
			font-size: 24px;
		}
	</style>
	
	<script src="https://code.jquery.com/jquery-1.12.1.min.js"></script>
	
	<script src="https://www.google.com/recaptcha/api.js"></script>
	@if (file_exists(public_path('vendor/contact_form/js/partial.js')))
	<script src="{{ cached_asset('vendor/contact_form/js/partial.js') }}"></script>
	@endif
	<script type="text/javascript">
	$(function() {
		{{-- ContactForm.init({
			base_url: {!! json_encode(route('contact_form::submit', [ ':id:' ])) !!}, 
			csrf_token: $('meta[name="csrf_token"]').attr('content'), 
			success_event_handler: function(id_contact_form) {
				alert($('.contact-form[data-id-contact-form="' + id_contact_form + '"] .success-message').html());
			}, 
			error_event_handler: function(id_contact_form) {
				alert('Error');
			}, 
			before_ajax_event_handler: function(id_contact_form) { }
		}); --}}
	});
	</script>
</head>
<body>
	@yield('content')

	@if (Config::get('neonbug.common.analytics.measurement_id') != '')
	<?php
	$ga_measurement_id = Config::get('neonbug.common.analytics.measurement_id');

	// visitors are recognized without cookies
	$ga_visitor = sha1(
		(array_key_exists('HTTP_USER_AGENT',      $_SERVER) ? $_SERVER['HTTP_USER_AGENT'] : '') .
		(array_key_exists('HTTP_ACCEPT',          $_SERVER) ? $_SERVER['HTTP_ACCEPT'] : '') .
		(array_key_exists('HTTP_ACCEPT_LANGUAGE', $_SERVER) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '') .
		(array_key_exists('REMOTE_ADDR',          $_SERVER) ? $_SERVER['REMOTE_ADDR'] : '')
	);
	$ga_config = [
		'client_id'  => hexdec(substr($ga_visitor, 0, 8)) . '.' . hexdec(substr($ga_visitor, 8, 8)),
		'session_id' => (string)(time() - time() % 1800), // all views in the same half hour are one session
		'allow_google_signals' => false
	];
	?>
	<script>
		// Google Analytics 4 can't be told not to use cookies, and it doesn't work if they're blocked,
		// so keep its cookies in memory instead of saving them
		(function() {
			var cookie = Object.getOwnPropertyDescriptor(Document.prototype, 'cookie');
			var ga_cookies = {};
			Object.defineProperty(document, 'cookie', {
				configurable: true,
				get: function() {
					var items = Object.keys(ga_cookies).map(function(name) { return name + '=' + ga_cookies[name]; });
					var saved = cookie.get.call(document);
					return (saved == '' ? [] : [ saved ]).concat(items).join('; ');
				},
				set: function(value) {
					var match = /^\s*(_ga[^=]*)=([^;]*)/.exec(value);
					if (match) ga_cookies[match[1]] = match[2];
					else cookie.set.call(document, value);
				}
			});
		})();

		window.dataLayer = window.dataLayer || [];
		function gtag() { dataLayer.push(arguments); }
		gtag('consent', 'default', {
			'analytics_storage': 'granted',
			'ad_storage': 'denied',
			'ad_user_data': 'denied',
			'ad_personalization': 'denied'
		});
		gtag('js', new Date());
		gtag('config', {!! json_encode($ga_measurement_id) !!}, {!! json_encode($ga_config) !!});
	</script>
	<script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($ga_measurement_id) }}"></script>
	@endif
	
	@yield('after-content', '')
</body>
</html>
