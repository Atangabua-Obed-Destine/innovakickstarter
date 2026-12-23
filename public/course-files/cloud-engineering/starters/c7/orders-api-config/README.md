# Nkwen Orders API (training copy): configuration from the environment

The real Orders API is a Laravel app built by the Software Engineering team. Sanaga made this small Python copy
with the same endpoints so you can learn containers without learning PHP.

  GET  /health          is the app up, and can it reach the database?
  GET  /orders          the latest orders
  GET  /orders/summary  count and total in FCFA, per payment method
  POST /orders          create an order

YOUR TASK (see the lesson): `orders_api/config.py` has the old server's settings written in the code,
including a database password. Make every setting come from an environment variable, then fix
`.gitignore` and `.dockerignore`. The tests tell you when you are done:

  python -m unittest -v
  docker build -t nkt/orders-api:1.4.0 .
  docker run --rm nkt/orders-api:1.4.0 ; echo "exit code: $?"
