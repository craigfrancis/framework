<?php

	// http://www.phpprime.com/doc/helpers/url/

	class url_base extends check {

		//--------------------------------------------------
		// Variables

			private $path_data = NULL;
			private $path_cache = NULL;

			private $parameters = [];
			private $fragment = NULL;
			private $format = NULL;
			private $scheme = NULL;
			private $schemes = ['http', 'https', 'mailto', 'tel'];
			private $dest_readable = false;

		//--------------------------------------------------
		// Setup

			public function __construct() {

				$k = NULL;

				foreach (func_get_args() as $k => $arg) {
					if (is_array($arg)) {

						$this->param_set($arg);

					} else if ($k == 0) { // First argument set, and not an array of parameters.

						$url = strval($arg); // Could also be a url object

						if (substr($url, 0, 1) == '/') {
							$url = config::get('url.prefix') . $url;
						}

						$this->path_data = @parse_url($url); // Avoid E_WARNING

						if (isset($this->path_data['fragment'])) {
							$this->fragment = $this->path_data['fragment'];
							unset($this->path_data['fragment']);
							if (count($this->path_data) == 0) {
								$this->path_data = NULL;
							}
						}

						if (isset($this->path_data['query'])) {
							set_error_handler('handle_error_to_exception');
							try {
								parse_str($this->path_data['query'], $this->parameters);
							} catch (error_exception $e) {
								$this->parameters = []; // e.g. PHP Warning: parse_str(): Input variable nesting level exceeded 64
							} finally {
								restore_error_handler();
							}
						}

					}
				}

				if ($k === NULL) {
					$this->_path_cache_update(); // No arguments, assume current url (path/query), where path_set() may be called next (keeping query string).
				}

			}

		//--------------------------------------------------
		// Clone

			public function clone($parameters = []) {
				$clone = clone $this;
				foreach ($parameters as $name => $value) {
					$clone->param_set($name, $value);
				}
				return $clone;
			}

		//--------------------------------------------------
		// Set

			public function format_set($format) {
				$this->format = $format;
				$this->path_cache = NULL;
			}

			public function schemes_allowed_set($schemes) {
				$this->schemes = [];
				foreach ($schemes as $scheme) {
					if (!preg_match('/^[a-z][a-z0-9\+\-\.]+\z/i', $scheme)) { // https://url.spec.whatwg.org/ - A URL-scheme string must be one ASCII alpha, followed by zero or more of ASCII alphanumeric, U+002B (+), U+002D (-), and U+002E (.)
						throw new error_exception('Invalid scheme provided', $scheme);
					} else if (strtolower($scheme) == 'javascript') {
						throw new error_exception('You are not allowed javascript URLs, they are far too dangerous');
					} else {
						$this->schemes[] = $scheme;
					}
				}
			}

			public function scheme_set($scheme) {
				$this->format = 'full';
				$this->scheme = $scheme; // Takes precedence over the value in path_data
				$this->path_cache = NULL;
			}

			public function scheme_get() {
				if ($this->scheme === NULL) {
					$this->scheme = ($this->path_data['scheme'] ?? NULL);
				}
				return $this->scheme;
			}

			public function path_get() {
				$this->_path_cache_update();
				return (isset($this->path_data['path']) ? $this->path_data['path'] : NULL);
			}

			public function path_set($value) {
				$this->path_data['path'] = $value;
				$this->path_cache = NULL;
			}

			public function host_get() {
				$this->_path_cache_update();
				return (isset($this->path_data['host']) ? $this->path_data['host'] : NULL);
			}

			public function host_set($value) {
				$this->path_data['host'] = $value;
				$this->path_cache = NULL;
			}

			public function auth_set($user, $pass = NULL) {
				$this->path_data['user'] = $user;
				$this->path_data['pass'] = $pass;
				$this->path_cache = NULL;
			}

			public function param_set($parameters, $value = '') {

				if (!is_array($parameters)) {
					$parameters = array($parameters => $value);
				}

				foreach ($parameters as $key => $value) { // Cannot use array_merge, as numerical based indexes will be appended.
					$this->parameters[$key] = $value; // Still allow NULL to be remembered, e.g. url('/path/:ref/', array('ref' => NULL))
				}

			}

			public function param_get($name, $default = NULL) {
				$this->_path_cache_update();
				return ($this->parameters[$name] ?? $default);
			}

			public function params_get() {
				$this->_path_cache_update();
				return $this->parameters;
			}

			public function fragment_get() {
				return $this->fragment;
			}

			public function fragment_set($value) {
				$this->fragment = rawurlencode($value);
			}

			public function fragment_set_raw($value) {
				$this->fragment = $value; // rawurlencode() breaks the PDF anchor '/path/to/file.pdf#page=4', and links such as GMail's '#inbox/1a1a1a1a1a1a1a1a'
			}

			public function dest_readable_set($value) {
				$this->dest_readable = $value;
			}

		//--------------------------------------------------
		// Get

			public function get($parameters = NULL) {

				//--------------------------------------------------
				// Base - done as a separate call so it's output
				// can be cached, as most of the time, only the
				// parameters change on each call.

					$this->_path_cache_update();

					$output = $this->path_cache;

				//--------------------------------------------------
				// Parameters

					if ($this->scheme == 'tel') {

						$ext = ($this->parameters['ext'] ?? ''); // https://datatracker.ietf.org/doc/html/rfc3966
						if (preg_match('/^[0-9]+\z/', $ext)) {
							$output .= ';ext=' . $ext;
						}

					} else {

						$query = $this->parameters;

						if (is_array($parameters)) {
							$query = array_merge($query, $parameters);
						}

						foreach ($query as $name => $value) {
							$pos = strpos($output, '/:' . $name . '/');
							if ($pos !== false) {
								$output = substr($output, 0, ($pos + 1)) . rawurlencode(strval($value)) . ($value === NULL ? '' : '/') . substr($output, $pos + strlen($name) + 3);
								unset($query[$name]);
							} else if ($value === NULL) {
								unset($query[$name]);
							} else if (is_array($value)) {
								$query[$name] = $value; // Array usage: ./path/?a[]=1&a[]=2&a[]=3
							} else {
								$query[$name] = strval($value); // Convert url objects to strings
							}
						}

						if (count($query) > 0) {
							$dest_readable = ($this->dest_readable ? ($query['dest'] ?? NULL) : NULL);
							if ($dest_readable) {
								unset($query['dest']);
								$dest_readable = rawurlencode($dest_readable);
								$dest_readable = str_replace('%2F', '/', $dest_readable);
									// https://en.wikipedia.org/wiki/Percent-encoding
									// In the "query" component of a URI (the part after a ? character), for example, / is still considered
									// a reserved character but it normally has no reserved purpose, unless a particular URI scheme says
									// otherwise. The character does not need to be percent-encoded when it has no reserved purpose.
							}
							$query = $this->_query_build($query);
							if ($dest_readable) {
								$query .= ($query ? '&' : '') . 'dest=' . $dest_readable;
							}
							if ($query != '') {
								$output .= '?' . $query;
							}
						}

						if ($this->fragment !== NULL) {
							$output .= '#' . $this->fragment;
						}

					}

				//--------------------------------------------------
				// Return

					return new url_immutable($output);

			}

			private function _query_build($values) {
				$values = array_filter($values, array($this, '_query_filter'));
				return http_build_query($values, '', '&', PHP_QUERY_RFC3986);
			}

			private function _query_filter($value) {
				return ($value !== ''); // Allow 0
			}

			private function _path_cache_update() {

				//--------------------------------------------------
				// Already done

					if ($this->path_cache !== NULL) {
						return;
					}

				//--------------------------------------------------
				// Scheme

					$scheme = $this->scheme_get();

					$scheme_set = ($scheme !== '' && $scheme !== NULL);

					if (!$scheme_set) {
						if (!isset($this->path_data['host']) || $this->path_data['host'] == config::get('output.domain')) {
							$scheme = (https_available() || config::get('request.https') ? 'https' : 'http'); // Go with HTTPS if possible
						} else {
							$scheme = 'http'; // Unfortunate browser default
						}
					}

					$scheme_http = in_array($scheme, ['http', 'https']);

					if (!in_array($scheme, $this->schemes)) { // Projection against 'javascript:' type links, and remember schemes like ' javascript:' (leading space) and "java\nscript:" also work in the browser.
						exit_with_error('Invalid scheme "' . $scheme . '"', 'Allowed schemes: ' . implode(', ', $this->schemes));
					}

				//--------------------------------------------------
				// Current path

					$current_path = config::get('request.path');

				//--------------------------------------------------
				// Fragment only URL

						// e.g. url('#example'), where the path should not be added.

					$fragment_only_url = ($this->path_data === NULL && count($this->parameters) == 0 && $this->fragment !== NULL && $this->format === NULL && $scheme_set === false);

				//--------------------------------------------------
				// If path is relative to current_path

					if ($scheme_http && isset($this->path_data['path']) && substr($this->path_data['path'], 0, 1) != '/') {

						$this->path_data['path'] = $current_path . '/' . $this->path_data['path'];

					}

				//--------------------------------------------------
				// No url data provided.

					if (!is_array($this->path_data) && !$fragment_only_url) {
						if ($scheme_http) {

							$this->path_data = array(
									'path' => $current_path, // Don't use parse_url() as we don't want "//domain/path" being mis-interpreted.
								);

							$query_string = config::get('request.query');
							if ($query_string !== '' && $query_string !== NULL) {

								set_error_handler('handle_error_to_exception');
								try {
									parse_str($query_string, $parameters);
								} catch (error_exception $e) {
									$parameters = []; // e.g. PHP Warning: parse_str(): Input variable nesting level exceeded 64
								} finally {
									restore_error_handler();
								}

								foreach ($parameters as $key => $value) {
									if (array_key_exists($key, $this->parameters)) {
										unset($parameters[$key]); // Already set parameters take priority (don't replace)
									}
								}

								$this->parameters = array_merge($parameters, $this->parameters); // Kept parameters go first (not appended at the end).

							}

						} else {

							exit_with_error('Missing data for a "' . $scheme . '" URL.');

						}
					}

				//--------------------------------------------------
				// Format

					$format = $this->format;

					if ($format === NULL) {
						$format = config::get('url.default_format');
					}

					if ($scheme_set || isset($this->path_data['host']) || isset($this->path_data['port']) || isset($this->path_data['user']) || isset($this->path_data['pass'])) {
						$format = 'full';
					}

					if ($format !== 'full' && $format !== 'relative') {
						$format = 'absolute'; // Default
					}

				//--------------------------------------------------
				// Build output

					//--------------------------------------------------
					// Start

						$output = '';

					//--------------------------------------------------
					// Scheme, host, etc

						if ($scheme == 'mailto' || $scheme == 'tel') {

							$output = $scheme . ':';

						} else if ($format == 'full') {

							if ($scheme_http && !isset($this->path_data['host'])) { // If it's a HTTP(S) scheme, for an unset host, we can assume the it's for the current origin.

								//--------------------------------------------------
								// Use current origin

									$output = config::get('output.origin');
									if ($output === NULL) {
										require_once(FRAMEWORK_ROOT . '/library/misc/origin.php');
										$output = config::get('output.origin');
										if ($output === NULL) {
											exit_with_error('The URL Origin cannot be determined - maybe set $config[\'output.domain\'], or $config[\'request.domain\']');
										}
									}

								//--------------------------------------------------
								// User

									if (isset($this->path_data['user'])) {
										$origin = parse_url($output); // Origin
										$output = $origin['scheme'] . '://' . rawurlencode($this->path_data['user']);
										if (isset($this->path_data['pass'])) {
											$output .= ':' . rawurlencode($this->path_data['pass']);
										}
										$output .= '@' . $origin['host'] . (isset($origin['port']) ? ':' . $origin['port'] : '');
									}

							} else {

								//--------------------------------------------------
								// Scheme

									$output .= $scheme . ($scheme_http ? '://' : ':'); // Double slashes are used ONLY when the syntax of the URL's <scheme-specific-part> contains a hierarchical structure as described in RFC 2396.

								//--------------------------------------------------
								// User

									if (isset($this->path_data['user'])) {
										$output .= rawurlencode($this->path_data['user']);
										if (isset($this->path_data['pass'])) {
											$output .= ':' . rawurlencode($this->path_data['pass']);
										}
										$output .= '@';
									}

								//--------------------------------------------------
								// Host

									if (isset($this->path_data['host'])) {
										$output .= $this->path_data['host'];
									}

								//--------------------------------------------------
								// Port

									if (isset($this->path_data['port'])) {
										$output .= ':' . $this->path_data['port'];
									}

							}

						}

					//--------------------------------------------------
					// Path

						if ($scheme_http) {

							if (!$fragment_only_url) {

								if (isset($this->path_data['path'])) {
									$path = $this->path_data['path'];
								} else if (!isset($this->path_data['host'])) {
									$path = $current_path;
								} else {
									$path = '/';
								}

								$path_new = path_to_array($path);

								if ($format == 'relative') {

									$k = 0; // Folders in common
									$j = 0; // Folders to work backwards from

									foreach (path_to_array($current_path) as $folder) {
										if (($j > 0) || (!isset($path_new[$k]) || $folder != $path_new[$k])) {
											$j++;
										} else {
											$k++;
										}
									}

									if ($j > 0) {
										$output .= str_repeat('../', $j);
									} else {
										$output .= './';
									}

									$output .= implode('/', array_splice($path_new, $k));

								} else {

									$output .= '/' . implode('/', $path_new);

								}

								if (substr($path, -1) == '/' && substr($output, -1) != '/') { // Output could be '../'
									$output .= '/';
								}

							}

						} else if ($scheme == 'tel') {

							if (preg_match('/^\+[0-9]+\z/', ($this->path_data['path'] ?? ''))) { // https://datatracker.ietf.org/doc/html/rfc3966
								$output .= $this->path_data['path'];
							} else {
								throw new error_exception('When creating a "tel:" URL, start with a "+" (to make it a global-number), and only use digits (to avoid parsing issues)', debug_dump($this->path_data ?? 'NULL'));
							}

						} else if (isset($this->path_data['path'])) { // e.g. a 'mailto:' URL

							$output .= rawurlencode($this->path_data['path']);

						}

				//--------------------------------------------------
				// Return

					$this->path_cache = $output;

			}

		//--------------------------------------------------
		// Shorter representation in debug_dump()

			public function _debug_dump() {
				return 'url("' . $this->get() . '")';
			}

		//--------------------------------------------------
		// String shorthand

			public function __toString() {
				return strval($this->get());
			}

	}

	final class url_immutable implements JsonSerializable {

		private $value = NULL;

		public function __construct($value) {
			if (!str_starts_with((debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['file'] ?? ''), FRAMEWORK_ROOT . '/')) {
				throw new error_exception('Do not create a "url_immutable" object directly, use a "url" helper.');
			}
			$this->value = $value;
		}

		public function _debug_dump() {
			return 'url_immutable("' . $this->value . '")';
		}

		public function __toString() {
			return $this->value;
		}

		#[ReturnTypeWillChange]
		public function jsonSerialize() { // If JSON encoded, fall back to being a simple string (typically going to the browser or API)
			return $this->value;
		}

		public function __unserialize($data) {
			throw new error_exception('Cannot unserialize');
		}

		public function __wakeup() {
			throw new error_exception('Cannot unserialize');
		}

	}

	// require_once(FRAMEWORK_ROOT . '/library/tests/class-url.php');

?>