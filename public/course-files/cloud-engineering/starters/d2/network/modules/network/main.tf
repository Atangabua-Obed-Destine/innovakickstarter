# The MungoCash network: the three-tier design of Chapter 5, as a module.
#   public subnets  x.x.11.0/24, x.x.12.0/24, x.x.13.0/24   load balancer
#   app subnets     x.x.21.0/24, x.x.22.0/24, x.x.23.0/24   agent API, no public address
#   data subnets    x.x.31.0/24, x.x.32.0/24, x.x.33.0/24   database
locals {
  prefix = "mgc-${var.environment}"

  # {"af-south-1a" = 0, "af-south-1b" = 1}: a stable key per zone, plus a number for the address plan.
  zones = { for i, zone in var.availability_zones : zone => i }

  tags = {
    client      = "mgc"
    environment = var.environment
    owner       = var.owner
    managed_by  = "terraform"
  }
}

resource "aws_vpc" "this" {
  cidr_block           = var.vpc_cidr
  enable_dns_support   = true
  enable_dns_hostnames = true
  tags                 = merge(local.tags, { Name = "${local.prefix}-vpc" })
}

resource "aws_internet_gateway" "this" {
  vpc_id = aws_vpc.this.id
  tags   = merge(local.tags, { Name = "${local.prefix}-igw" })
}

resource "aws_subnet" "public" {
  for_each          = local.zones
  vpc_id            = aws_vpc.this.id
  availability_zone = each.key
  cidr_block        = cidrsubnet(var.vpc_cidr, 8, 11 + each.value)
  tags              = merge(local.tags, { Name = "${local.prefix}-public-${each.key}", tier = "public" })
}

# TODO 1: aws_subnet "app" and aws_subnet "data", the same way, with their own numbers from the address plan above
#         and their own Name and tier tags.

# Public subnets send internet traffic to the internet gateway.
resource "aws_route_table" "public" {
  vpc_id = aws_vpc.this.id
  route {
    cidr_block = "0.0.0.0/0"
    gateway_id = aws_internet_gateway.this.id
  }
  tags = merge(local.tags, { Name = "${local.prefix}-public" })
}

# App and data subnets have no internet route at all (a NAT gateway costs money every hour: add it only when needed).
resource "aws_route_table" "private" {
  vpc_id = aws_vpc.this.id
  tags   = merge(local.tags, { Name = "${local.prefix}-private" })
}

resource "aws_route_table_association" "public" {
  for_each       = local.zones
  subnet_id      = aws_subnet.public[each.key].id
  route_table_id = aws_route_table.public.id
}

# TODO 2: aws_route_table_association "app" and "data": both use the PRIVATE route table.
