#!/bin/bash

PROJECT_DIR="/home/nitesh/Desktop/Projects/Reminder System"
PORT=8000
URL="http://localhost:$PORT"

# Kill any existing PHP server on this port
fuser -k ${PORT}/tcp 2>/dev/null

# Start PHP dev server in background
cd "$PROJECT_DIR"
php -S localhost:$PORT > /tmp/reminder_server.log 2>&1 &

# Wait for server to be ready
sleep 1

# Open in default browser
xdg-open "$URL"
