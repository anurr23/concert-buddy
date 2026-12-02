<?php

class PaymentMethodModel extends Model
{
    public function active(): array
    {
        return $this->all("SELECT * FROM payment_methods WHERE status = 'active' ORDER BY name");
    }

    public function activeCash(): array
    {
        return $this->all("SELECT * FROM payment_methods WHERE status = 'active' AND method_type = 'cash' ORDER BY name");
    }

    public function activeNonCash(): array
    {
        return $this->all(
            "SELECT * FROM payment_methods WHERE status = 'active' AND method_type <> 'cash'
             ORDER BY FIELD(method_type,'transfer','ewallet','qris'), id"
        );
    }
}
