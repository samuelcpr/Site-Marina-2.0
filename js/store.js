/**
 * STORE.JS - Gerenciador de Estado e Persistência (LocalStorage)
 * Padrão Singleton para acesso global aos dados.
 */

const DefaultData = {
    config: {
        name: "Sabor & Arte Bistrô",
        whatsapp: "5511999999999",
        logo: "https://cdn-icons-png.flaticon.com/512/857/857681.png",
        banner: "https://images.unsplash.com/photo-1504674900247-0877df9cc836?auto=format&fit=crop&w=1200&q=80",
        currency: "R$"
    },
    categories: [
        { id: 1, name: "Hambúrgueres", slug: "burgers" },
        { id: 2, name: "Bebidas", slug: "drinks" },
        { id: 3, name: "Sobremesas", slug: "desserts" }
    ],
    products: [
        { id: 1, name: "X-Bacon Artesanal", desc: "180g carne, bacon crocante, cheddar.", price: 29.90, category: 1, image: "https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=500&q=60", stock: 50 },
        { id: 2, name: "Coca-Cola Lata", desc: "Gelada 350ml.", price: 6.00, category: 2, image: "https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=500&q=60", stock: 100 },
        { id: 3, name: "Pudim de Leite", desc: "Sem furinhos, com calda de caramelo.", price: 12.00, category: 3, image: "https://images.unsplash.com/photo-1593035623062-817c7293b4a4?auto=format&fit=crop&w=500&q=60", stock: 20 }
    ],
    orders: [],
    messages: []
};

class Store {
    constructor() {
        this.dbName = "GourmetSystemDB";
        this.init();
    }

    init() {
        if (!localStorage.getItem(this.dbName)) {
            localStorage.setItem(this.dbName, JSON.stringify(DefaultData));
        }
        this.data = JSON.parse(localStorage.getItem(this.dbName));
    }

    save() {
        localStorage.setItem(this.dbName, JSON.stringify(this.data));
    }

    get(key) { return this.data[key]; }

    add(key, item) {
        item.id = Date.now();
        this.data[key].push(item);
        this.save();
        return item;
    }

    update(key, id, newData) {
        const index = this.data[key].findIndex(i => i.id == id);
        if (index !== -1) {
            this.data[key][index] = { ...this.data[key][index], ...newData };
            this.save();
        }
    }

    delete(key, id) {
        this.data[key] = this.data[key].filter(i => i.id != id);
        this.save();
    }

    addOrder(order) {
        this.add('orders', { ...order, date: new Date().toISOString() });
        order.items.forEach(item => {
            const product = this.data.products.find(p => p.id == item.id);
            if (product) {
                product.stock = Math.max(0, product.stock - item.qty);
            }
        });
        this.save();
    }
}

const db = new Store();
