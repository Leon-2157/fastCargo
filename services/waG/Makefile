.PHONY: all build run install clean reset-password docker-build docker-up docker-down

BINARY_NAME=wa-gateway
SRC=./cmd/wa-gateway

all: build

build:
	@mkdir -p bin
	@echo "[Build] Compiling $(BINARY_NAME)..."
	go build -o bin/$(BINARY_NAME) $(SRC)
	@echo "[Build] Binary created at bin/$(BINARY_NAME)"

run:
	@echo "[Run] Starting $(BINARY_NAME)..."
	go run $(SRC)

install:
	@mkdir -p $(HOME)/.local/bin
	@echo "[Install] Installing $(BINARY_NAME) to $(HOME)/.local/bin/..."
	go build -o $(HOME)/.local/bin/$(BINARY_NAME) $(SRC)
	@echo "[Install] 'wa-gateway' is now available in your terminal."

reset-password:
	@go run $(SRC) --reset-password

clean:
	@rm -rf bin/
	@echo "[Clean] Done."

docker-build:
	docker build -t wa-gateway .

docker-up:
	docker compose up -d

docker-down:
	docker compose down
