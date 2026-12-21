{{-- The upload form's data attributes for a piece the server or a proxy refused, read by the page's upload script. --}}
data-too-large-piece="The server refused a piece of the upload as too large: a proxy in front of TekStacks limits the request size. Let it take requests of at least {{ \Illuminate\Support\Number::fileSize($pieceBytes) }}, then try again."
data-expired="The installer session expired. Reload the page and enter the install token again."
data-server-error="The server failed while taking the upload. Run docker compose logs app on the server to see why, then try again."
