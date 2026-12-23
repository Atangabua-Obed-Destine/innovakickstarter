# Security groups: internet -> load balancer (443) -> agent API (app_port) -> database (3306). Nothing else.
resource "aws_security_group" "lb" {
  name        = "${local.prefix}-lb"
  description = "Load balancer: HTTPS from the internet"
  vpc_id      = aws_vpc.this.id
  tags        = local.tags
}

resource "aws_security_group" "app" {
  name        = "${local.prefix}-app"
  description = "Agent API: traffic only from the load balancer"
  vpc_id      = aws_vpc.this.id
  tags        = local.tags
}

resource "aws_security_group" "data" {
  name        = "${local.prefix}-data"
  description = "Database: MySQL only from the agent API"
  vpc_id      = aws_vpc.this.id
  tags        = local.tags
}

resource "aws_vpc_security_group_ingress_rule" "lb_https" {
  security_group_id = aws_security_group.lb.id
  description       = "HTTPS from the internet"
  cidr_ipv4         = "0.0.0.0/0"
  from_port         = 443
  to_port           = 443
  ip_protocol       = "tcp"
}

# TODO 3: four more rules. Each one names a security group (referenced_security_group_id), never an address range.
#   aws_vpc_security_group_egress_rule  "lb_to_app"      from lb to app    port var.app_port
#   aws_vpc_security_group_ingress_rule "app_from_lb"    into app from lb  port var.app_port
#   aws_vpc_security_group_egress_rule  "app_to_data"    from app to data  port 3306
#   aws_vpc_security_group_ingress_rule "data_from_app"  into data from app  port 3306
