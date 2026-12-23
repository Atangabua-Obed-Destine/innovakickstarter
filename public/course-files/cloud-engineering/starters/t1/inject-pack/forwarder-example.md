# Option C: the nginx rule the Ops Desk tested on 12 January

For reading only. Your job is to decide, not to type this on a server.

```nginx
# /etc/nginx/sites-available/api-forward   (on nkt-shop01)
server {
    listen 443 ssl;
    server_name api.nkwen.example;
    ssl_certificate     /etc/ssl/nkwen/api.crt;
    ssl_certificate_key /etc/ssl/nkwen/api.key;

    resolver 10.20.0.53 valid=60s;
    set $new_api "nkt-prod-alb-1987654321.af-south-1.elb.amazonaws.com";

    location / {
        proxy_pass https://$new_api;
        proxy_ssl_server_name on;
        proxy_ssl_name api.nkwen.example;
        proxy_set_header Host api.nkwen.example;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
    }
}
```

Undo: put the maintenance page back and reload nginx.
