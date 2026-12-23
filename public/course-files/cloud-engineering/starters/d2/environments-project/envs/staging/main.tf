# TODO: the same two module blocks and outputs as envs/dev/main.tf, with ONE difference:
# staging does not follow every commit. It uses a released version of your modules (a Git tag), like this:
#   source = "git::https://github.com/YOUR-USERNAME/mgc-infra.git//modules/network?ref=v1.0.0"
