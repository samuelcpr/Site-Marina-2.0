<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat - {{ $customerName }}</title>
    <link rel="stylesheet" href="/css/admin.css">
    <style>
        body {
            margin: 0;
            padding: 20px;
            font-family: Arial, sans-serif;
            background: #f5f5f5;
        }
        .chat-popup {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            height: calc(100vh - 40px);
            display: flex;
            flex-direction: column;
        }
        .chat-popup-header {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .chat-popup-messages {
            flex: 1;
            padding: 15px;
            overflow-y: auto;
            max-height: calc(100vh - 200px);
        }
        .chat-popup-input {
            padding: 15px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            gap: 10px;
        }
        .chat-popup-input input {
            flex: 1;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .chat-popup-input button {
            padding: 10px 20px;
            background: #007bff;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        .chat-msg {
            margin-bottom: 10px;
            padding: 8px 12px;
            border-radius: 6px;
            max-width: 70%;
        }
        .chat-msg.admin {
            background: #007bff;
            color: white;
            margin-left: auto;
        }
        .chat-msg.customer {
            background: #f1f1f1;
            color: #333;
        }
        .chat-msg.system {
            background: #fff3cd;
            color: #856404;
            font-style: italic;
        }
    </style>
</head>
<body>
    <div class="chat-popup">
        <div class="chat-popup-header">
            <strong>Chat com {{ $customerName }}</strong>
            <button onclick="window.close()" style="background: none; border: none; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <div id="chat-messages" class="chat-popup-messages">
            <!-- Messages will be loaded here -->
        </div>
        <div class="chat-popup-input">
            <input type="text" id="chat-text" placeholder="Digite sua mensagem..." onkeypress="if(event.key === 'Enter') sendMessage()">
            <button onclick="sendMessage()">Enviar</button>
        </div>
    </div>

    <script>
        let customerId = {{ $customerId }};
        let customerName = '{{ $customerName }}';

        async function loadMessages() {
            try {
                const response = await fetch(`/api/admin/messages/${customerId}`, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/json'
                    }
                });
                const data = await response.json();
                if (data.success) {
                    renderMessages(data.items);
                }
            } catch (error) {
                console.error('Error loading messages:', error);
            }
        }

        function renderMessages(messages) {
            const container = document.getElementById('chat-messages');
            container.innerHTML = messages.reverse().map(msg => `
                <div class="chat-msg ${msg.sender}">
                    ${msg.body}
                </div>
            `).join('');
            container.scrollTop = container.scrollHeight;
        }

        async function sendMessage() {
            const input = document.getElementById('chat-text');
            const text = input.value.trim();
            if (!text) return;

            try {
                const response = await fetch('/api/admin/messages', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        customer_id: customerId,
                        body: text
                    })
                });
                const data = await response.json();
                if (data.success) {
                    input.value = '';
                    loadMessages();
                }
            } catch (error) {
                console.error('Error sending message:', error);
            }
        }

        // Load messages on page load
        loadMessages();

        // Refresh messages every 5 seconds
        setInterval(loadMessages, 5000);
    </script>
</body>
</html>