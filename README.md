# Multi-Gateway Payment API

Uma API RESTful para gerenciamento de pagamentos multi-gateway com fallback automático entre gateways de pagamento.

## Requisitos

- Docker e Docker Compose
- PHP 8.1+
- MySQL 8.0+
- Composer

## Instalação e Configuração

### 1. Clonar o Repositório

```bash
git clone <repository-url>
cd projeto_apirest
```

### 2. Configurar Variáveis de Ambiente

Copie o arquivo `.env.example` para `.env`:

```bash
cp .env.example .env
```

Configure as seguintes variáveis no arquivo `.env`:

```env
APP_NAME="Multi-Gateway Payment API"
APP_ENV=local
APP_KEY=base64:YourAppKeyHere
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=multi_gateway_payments
DB_USERNAME=root
DB_PASSWORD=secret

JWT_SECRET=your_jwt_secret_key_here_make_it_long_and_random

GATEWAY_1_URL=http://localhost:3001
GATEWAY_2_URL=http://localhost:3002
GATEWAY_2_TOKEN=tk_f2198cc671b5289fa856
GATEWAY_2_SECRET=3d15e8ed6131446ea7e3456728b1211f
```

### 3. Iniciar os Serviços com Docker

```bash
docker-compose up -d
```

Este comando irá iniciar:
- **API Laravel** na porta 8000
- **MySQL** na porta 3306
- **Gateway Mock** nas portas 3001 e 3002
- **Nginx** como servidor web

### 4. Executar Migrations e Seeders

```bash
docker-compose exec app php artisan migrate
docker-compose exec app php artisan db:seed
```

### 5. Gerar Chave JWT

```bash
docker-compose exec app php artisan jwt:secret
```

## Estrutura do Banco de Dados

### Tabelas Principais

- **users**: Usuários do sistema (admin/user)
- **gateways**: Configurações dos gateways de pagamento
- **clients**: Clientes que realizam compras
- **products**: Produtos disponíveis para compra
- **transactions**: Transações de pagamento
- **transaction_products**: Relacionamento entre transações e produtos

## Detalhamento das Rotas

### Rotas Públicas

#### Autenticação
- `POST /api/auth/login` - Realizar login
  ```json
  {
    "email": "admin@example.com",
    "password": "password123"
  }
  ```

#### Compras
- `POST /api/purchase` - Realizar uma compra
  ```json
  {
    "client_name": "João Silva",
    "client_email": "joao@example.com",
    "products": [
      {
        "product_id": 1,
        "quantity": 2
      }
    ],
    "card_number": "5569000000006063",
    "cvv": "010"
  }
  ```

### Rotas Protegidas (Requerem Autenticação)

#### Perfil do Usuário
- `GET /api/auth/me` - Obter dados do usuário autenticado
- `POST /api/auth/logout` - Realizar logout
- `POST /api/auth/refresh` - Atualizar token JWT

### Rotas Administrativas (Requerem Role: Admin)

#### Gerenciamento de Gateways
- `GET /api/admin/gateways` - Listar todos os gateways
- `PUT /api/admin/gateways/{id}/status` - Ativar/desativar gateway
- `PUT /api/admin/gateways/{id}/priority` - Alterar prioridade do gateway

#### Gerenciamento de Usuários
- `GET /api/admin/users` - Listar usuários
- `POST /api/admin/users` - Criar usuário
- `PUT /api/admin/users/{id}` - Atualizar usuário
- `DELETE /api/admin/users/{id}` - Excluir usuário

#### Gerenciamento de Produtos
- `GET /api/admin/products` - Listar produtos
- `POST /api/admin/products` - Criar produto
- `PUT /api/admin/products/{id}` - Atualizar produto
- `DELETE /api/admin/products/{id}` - Excluir produto

#### Gerenciamento de Clientes
- `GET /api/admin/clients` - Listar todos os clientes
- `GET /api/admin/clients/{id}` - Detalhes do cliente e suas compras

#### Gerenciamento de Transações
- `GET /api/admin/transactions` - Listar todas as transações
- `GET /api/admin/transactions/{id}` - Detalhes de uma transação
- `POST /api/admin/transactions/{id}/refund` - Realizar reembolso

## Funcionalidades do Sistema

### Multi-Gateway com Fallback

O sistema implementa um sistema de fallback automático entre gateways:

1. **Prioridade**: Os gateways são ordenados por prioridade (campo `priority`)
2. **Fallback**: Se o primeiro gateway falhar, o sistema tenta automaticamente o próximo
3. **Sucesso**: Se qualquer gateway retornar sucesso, a transação é marcada como completada
4. **Falha Total**: Se todos os gateways falharem, a transação é marcada como falha

### Validação de Dados

- Validação rigorosa de todos os inputs
- Formatação automática de valores monetários
- Validação de dados de cartão de crédito

### Sistema de Roles

- **Admin**: Acesso total a todas as funcionalidades
- **User**: Acesso limitado (pode realizar compras)

### Testes Automatizados (TDD)

O projeto inclui testes automatizados:

```bash
# Executar todos os testes
docker-compose exec app php artisan test

# Executar testes específicos
docker-compose exec app php artisan test tests/Feature/TransactionTest.php
docker-compose exec app php artisan test tests/Unit/GatewayServiceTest.php
```

## Exemplos de Uso

### 1. Criar Usuário Admin

```bash
curl -X POST http://localhost:8000/api/admin/users \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -d '{
    "email": "admin@example.com",
    "password": "password123",
    "role": "admin"
  }'
```

### 2. Realizar Login

```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "admin@example.com",
    "password": "password123"
  }'
```

### 3. Criar Produto

```bash
curl -X POST http://localhost:8000/api/admin/products \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -d '{
    "name": "Produto Exemplo",
    "amount": 99.99
  }'
```

### 4. Realizar Compra

```bash
curl -X POST http://localhost:8000/api/purchase \
  -H "Content-Type: application/json" \
  -d '{
    "client_name": "Cliente Teste",
    "client_email": "cliente@example.com",
    "products": [
      {
        "product_id": 1,
        "quantity": 2
      }
    ],
    "card_number": "5569000000006063",
    "cvv": "010"
  }'
```

## Mock dos Gateways

O projeto utiliza o mock de gateways fornecido:

- **Gateway 1**: http://localhost:3001
- **Gateway 2**: http://localhost:3002

### Cartões de Teste

- **Cartão Válido**: `5569000000006063` com CVV `010`
- **Cartão Inválido (Gateway 1)**: CVV `100` ou `200`
- **Cartão Inválido (Gateway 2)**: CVV `200` ou `300`

## Arquitetura e Padrões

### Estrutura MVC

- **Models**: Lógica de negócio e acesso ao banco
- **Controllers**: Manipulação de requisições HTTP
- **Services**: Lógica de negócio complexa (integração com gateways)

### Padrões Utilizados

- **Repository Pattern**: Abstração do acesso a dados
- **Service Layer**: Separação da lógica de negócio
- **Dependency Injection**: Injeção de dependências
- **Middleware**: Interceptação de requisições

## Monitoramento e Logs

- Logs de erros são registrados automaticamente
- Logs de integração com gateways
- Logs de auditoria para ações administrativas

## Segurança

- Autenticação JWT
- Validação rigorosa de inputs
- Proteção contra CSRF
- Rate limiting na API
- Role-based access control

## Desenvolvimento

### Adicionando Novos Gateways

Para adicionar um novo gateway:

1. Crie um novo método na classe `GatewayService`
2. Adicione a lógica de processamento específica do gateway
3. Atualize o método `processWithGateway` para incluir o novo gateway
4. Configure as variáveis de ambiente necessárias

### Executando Testes

```bash
# Testes de Feature
docker-compose exec app php artisan test tests/Feature/

# Testes Unitários
docker-compose exec app php artisan test tests/Unit/

# Coverage de Testes
docker-compose exec app php artisan test --coverage
```

## Troubleshooting

### Problemas Comuns

1. **Erro de Conexão com MySQL**
   - Verifique se o container MySQL está rodando
   - Confirme as credenciais no arquivo .env

2. **Erro de Token JWT**
   - Execute `php artisan jwt:secret` para gerar uma chave
   - Verifique se a chave está configurada no .env

3. **Gateway Não Responde**
   - Verifique se o container do gateway mock está rodando
   - Confirme as portas 3001 e 3002 estão disponíveis

### Logs Úteis

```bash
# Logs da aplicação
docker-compose logs app

# Logs do MySQL
docker-compose logs mysql

# Logs do Nginx
docker-compose logs nginx
```

## Contribuição

1. Fork do projeto
2. Criar branch para feature
3. Commit das mudanças
4. Push para o branch
5. Abrir Pull Request

## Licença

MIT License
