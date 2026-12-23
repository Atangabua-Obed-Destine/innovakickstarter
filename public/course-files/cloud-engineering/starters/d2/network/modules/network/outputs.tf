output "vpc_id" {
  description = "Id of the VPC."
  value       = aws_vpc.this.id
}

output "subnet_cidrs" {
  description = "Address plan: tier, then zone, then range."
  value = {
    public = { for zone, s in aws_subnet.public : zone => s.cidr_block }
    app    = { for zone, s in aws_subnet.app : zone => s.cidr_block }  # works after TODO 1
    data   = { for zone, s in aws_subnet.data : zone => s.cidr_block } # works after TODO 1
  }
}

# TODO 4: output "app_subnet_ids": the ids of the app subnets, in the order of var.availability_zones.
#         output "security_group_ids": an object with lb, app and data.
