#!/usr/bin/env bash
# =============================================================================
# PHASE 1: Complete Server Rebuild — Ubuntu 24.04 (4 vCPU, 16GB RAM)
# Dar-Elkhebra CRM — HIGH-PERFORMANCE SaaS BACKEND
# Run as root or with sudo. Targets: 1000+ req/s, 1500+ concurrent, 0% errors.
# =============================================================================

set -e
export DEBIAN_FRONTEND=noninteractive

echo "=== Phase 1: Server rebuild — Nginx, PHP 8.3, Redis, MySQL 8, Supervisor, wrk ==="

# --- Repos & base ---
apt-get update -y
apt-get install -y software-properties-common curl ca-certificates gnupg2

# PHP 8.3
add-apt-repository -y ppa:ondrej/php
apt-get update -y
apt-get install -y \
  php8.3-fpm \
  php8.3-cli \
  php8.3-common \
  php8.3-mysql \
  php8.3-xml \
  php8.3-curl \
  php8.3-mbstring \
  php8.3-zip \
  php8.3-bcmath \
  php8.3-intl \
  php8.3-redis \
  php8.3-opcache

# Nginx (latest stable from distro)
apt-get install -y nginx

# Redis
apt-get install -y redis-server

# MySQL 8
apt-get install -y mysql-server

# Supervisor + wrk (load testing)
apt-get install -y supervisor wrk

echo "=== Phase 1 packages installed. Apply configs from deployment/ (see PERFORMANCE-DEPLOYMENT-MASTER.md) ==="
echo "Next: copy php-fpm-www-extreme.conf, php-opcache-extreme.ini, nginx-extreme.conf, redis-production.conf, supervisor-laravel-worker-extreme.conf, mysqld-extreme.cnf to system and restart services."
